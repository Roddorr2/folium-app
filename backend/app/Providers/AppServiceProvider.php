<?php

namespace App\Providers;

use App\Domain\Contracts\CirculationRepositoryInterface;
use App\Domain\Contracts\WorkRepositoryInterface;
use App\Domain\Services\CirculationService;
use App\Infrastructure\Persistence\EloquentCirculationRepository;
use App\Infrastructure\Persistence\EloquentWorkRepository;
use App\Models\Branch;
use App\Models\Loan;
use App\Models\Work;
use App\Policies\BranchPolicy;
use App\Policies\LoanPolicy;
use App\Policies\TransferPolicy;
use App\Policies\WorkPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(WorkRepositoryInterface::class, EloquentWorkRepository::class);
        $this->app->bind(CirculationRepositoryInterface::class, EloquentCirculationRepository::class);

        $this->app->bind(CirculationService::class, function ($app) {
            return new CirculationService(
                repository: $app->make(CirculationRepositoryInterface::class),
                maxActiveLoans: (int) config('circulation.max_active_loans', CirculationService::DEFAULT_MAX_ACTIVE_LOANS),
                defaultLoanDays: (int) config('circulation.default_loan_days', CirculationService::DEFAULT_LOAN_DAYS),
                overdueSuspensionMultiplier: (int) config(
                    'circulation.overdue_suspension_multiplier',
                    CirculationService::DEFAULT_OVERDUE_SUSPENSION_MULTIPLIER
                ),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Work::class, WorkPolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(Loan::class, LoanPolicy::class);

        // Named Gates for Domain Capabilities
        Gate::define('manage-catalog', fn ($user) => (new WorkPolicy)->create($user));
        Gate::define('manage-branches', fn ($user) => (new BranchPolicy)->create($user));
        Gate::define('can-issue-loans', fn ($user) => (new LoanPolicy)->canIssueAnyLoan($user));
        Gate::define('can-return-loans', fn ($user) => (new LoanPolicy)->canIssueAnyLoan($user));
        Gate::define('issue-loan', fn ($user, $branchId) => (new LoanPolicy)->issueLoan($user, $branchId));
        Gate::define('return-loan', fn ($user, $branchId) => (new LoanPolicy)->returnLoan($user, $branchId));
        Gate::define('manage-transfers', fn ($user) => (new TransferPolicy)->markAsLost($user));
    }
}
