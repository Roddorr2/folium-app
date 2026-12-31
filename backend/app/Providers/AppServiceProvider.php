<?php

namespace App\Providers;

use App\Domain\Contracts\BarcodeRepositoryInterface;
use App\Domain\Contracts\CirculationRepositoryInterface;
use App\Domain\Contracts\NotifierInterface;
use App\Domain\Contracts\ReservationRepositoryInterface;
use App\Domain\Contracts\SearcherInterface;
use App\Domain\Contracts\TransferRepositoryInterface;
use App\Domain\Contracts\WorkRepositoryInterface;
use App\Domain\Services\CirculationService;
use App\Domain\Services\ReservationService;
use App\Domain\Services\TransferService;
use App\Domain\Strategies\InterBranchTransfer;
use App\Domain\Strategies\SameBranchTransfer;
use App\Infrastructure\Notifications\DatabaseNotifier;
use App\Infrastructure\Persistence\EloquentBarcodeRepository;
use App\Infrastructure\Persistence\EloquentCirculationRepository;
use App\Infrastructure\Persistence\EloquentReservationRepository;
use App\Infrastructure\Persistence\EloquentTransferRepository;
use App\Infrastructure\Persistence\EloquentWorkRepository;
use App\Infrastructure\Search\DatabaseSearcher;
use App\Infrastructure\Search\FallbackSearcher;
use App\Infrastructure\Search\MeilisearchSearcher;
use App\Models\Branch;
use App\Models\Loan;
use App\Models\Reservation;
use App\Models\Transfer;
use App\Models\Work;
use App\Policies\BranchPolicy;
use App\Policies\LoanPolicy;
use App\Policies\ReservationPolicy;
use App\Policies\TransferPolicy;
use App\Policies\WorkPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(BarcodeRepositoryInterface::class, EloquentBarcodeRepository::class);
        $this->app->bind(WorkRepositoryInterface::class, EloquentWorkRepository::class);
        $this->app->bind(CirculationRepositoryInterface::class, EloquentCirculationRepository::class);
        $this->app->bind(TransferRepositoryInterface::class, EloquentTransferRepository::class);
        $this->app->bind(ReservationRepositoryInterface::class, EloquentReservationRepository::class);
        $this->app->bind(NotifierInterface::class, DatabaseNotifier::class);

        $this->app->bind(SearcherInterface::class, function () {
            $databaseSearcher = new DatabaseSearcher;

            if (config('search.driver', 'database') === 'meilisearch') {
                $meilisearch = new MeilisearchSearcher(
                    host: (string) config('search.meilisearch.host', 'http://127.0.0.1:7700'),
                    apiKey: (string) config('search.meilisearch.key', ''),
                    indexName: (string) config('search.meilisearch.index', 'works'),
                    timeoutSeconds: (float) config('search.meilisearch.timeout', 1.5),
                );

                return new FallbackSearcher(
                    primary: $meilisearch,
                    fallback: $databaseSearcher,
                    fallbackEnabled: (bool) config('search.fallback_to_database', true),
                );
            }

            return $databaseSearcher;
        });

        $this->app->bind(TransferService::class, function ($app) {
            return new TransferService(
                repository: $app->make(TransferRepositoryInterface::class),
                strategies: [
                    new InterBranchTransfer,
                    new SameBranchTransfer,
                ],
                notifier: $app->make(NotifierInterface::class),
                eventDispatcher: fn (object $event) => event($event),
            );
        });

        $this->app->bind(ReservationService::class, function ($app) {
            return new ReservationService(
                repository: $app->make(ReservationRepositoryInterface::class),
                notifier: $app->make(NotifierInterface::class),
                eventDispatcher: fn (object $event) => event($event),
                holdHours: (int) config('circulation.reservation_hold_hours', ReservationService::DEFAULT_HOLD_HOURS),
                maxActiveReservations: (int) config('circulation.max_active_reservations', ReservationService::DEFAULT_MAX_ACTIVE_RESERVATIONS),
            );
        });

        $this->app->bind(CirculationService::class, function ($app) {
            return new CirculationService(
                repository: $app->make(CirculationRepositoryInterface::class),
                maxActiveLoans: (int) config('circulation.max_active_loans', CirculationService::DEFAULT_MAX_ACTIVE_LOANS),
                defaultLoanDays: (int) config('circulation.default_loan_days', CirculationService::DEFAULT_LOAN_DAYS),
                overdueSuspensionMultiplier: (int) config(
                    'circulation.overdue_suspension_multiplier',
                    CirculationService::DEFAULT_OVERDUE_SUSPENSION_MULTIPLIER
                ),
                notifier: $app->make(NotifierInterface::class),
                eventDispatcher: fn (object $event) => event($event),
                reservationHoldHours: (int) config('circulation.reservation_hold_hours', CirculationService::DEFAULT_RESERVATION_HOLD_HOURS),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Brute-force protection on login endpoint
        RateLimiter::for('login', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email', '')));
            $key = ($email !== '' ? $email : 'anonymous').'|'.$request->ip();

            return Limit::perMinute(5)->by($key)->response(function () {
                return response()->json([
                    'status' => 'too_many_requests',
                    'message' => 'Demasiados intentos de inicio de sesión. Intente nuevamente en un minuto.',
                ], 429);
            });
        });

        // Abuse protection on public reader registration endpoint
        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip())->response(function () {
                return response()->json([
                    'status' => 'too_many_requests',
                    'message' => 'Demasiados intentos de registro. Intente nuevamente en un minuto.',
                ], 429);
            });
        });

        Gate::policy(Work::class, WorkPolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(Loan::class, LoanPolicy::class);
        Gate::policy(Transfer::class, TransferPolicy::class);
        Gate::policy(Reservation::class, ReservationPolicy::class);

        // Named Gates for Domain Capabilities
        Gate::define('manage-catalog', fn ($user) => (new WorkPolicy)->create($user));
        Gate::define('manage-branches', fn ($user) => (new BranchPolicy)->create($user));
        Gate::define('can-issue-loans', fn ($user) => (new LoanPolicy)->canIssueAnyLoan($user));
        Gate::define('can-return-loans', fn ($user) => (new LoanPolicy)->canIssueAnyLoan($user));
        Gate::define('issue-loan', fn ($user, $branchId) => (new LoanPolicy)->issueLoan($user, $branchId));
        Gate::define('return-loan', fn ($user, $branchId) => (new LoanPolicy)->returnLoan($user, $branchId));
        Gate::define('view-transfers', fn ($user) => (new TransferPolicy)->viewAny($user));
        Gate::define('initiate-transfer', fn ($user) => (new TransferPolicy)->initiate($user));
        Gate::define('can-receive-transfers', fn ($user) => (new TransferPolicy)->canReceiveAny($user));
        Gate::define('receive-transfer', fn ($user, $destinationBranchId) => (new TransferPolicy)->receive($user, $destinationBranchId));
        Gate::define('manage-transfers', fn ($user) => (new TransferPolicy)->markAsLost($user));
        Gate::define('create-reservation', fn ($user) => (new ReservationPolicy)->create($user));
        Gate::define('view-staff-reservations', fn ($user) => (new ReservationPolicy)->viewStaffQueue($user));
        Gate::define('cancel-reservation', fn ($user, $reservationOwnerId, $pickupBranchId = null) => (new ReservationPolicy)->cancel($user, $reservationOwnerId, $pickupBranchId));
    }
}
