<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Contracts\NotifierInterface;
use App\Domain\Contracts\ReservationRepositoryInterface;
use App\Domain\Events\ReservationAssignedEvent;
use App\Domain\Exceptions\ReservationConflictException;
use App\Domain\Exceptions\ReservationIneligibleException;
use App\Domain\Services\ReservationService;
use DateTimeImmutable;
use DateTimeInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ReservationServiceTest extends TestCase
{
    #[Test]
    public function it_creates_fifo_reservation_when_no_available_copies_exist_and_enforces_eligibility(): void
    {
        $repo = new InMemoryReservationRepository(
            works: [104 => true, 101 => true],
            branches: [1 => 'Sede Lima Central', 3 => 'Sede Cusco'],
            users: [
                6 => ['id' => 6, 'name' => 'Lector A', 'suspended_until' => null],
                7 => ['id' => 7, 'name' => 'Lector Suspendido', 'suspended_until' => '2099-01-01T00:00:00+00:00'],
            ],
            availableCountByWork: [104 => 0, 101 => 2]
        );

        $service = new ReservationService($repo, maxActiveReservations: 2);
        $now = new DateTimeImmutable('2026-12-19 10:00:00+00:00');

        // 1. Valid reservation when 0 copies available
        $created = $service->createReservation(104, 6, 3, now: $now);
        $this->assertSame('pending', $created['status']);
        $this->assertSame(1, $created['queue_position']);

        // 2. Duplicate active reservation for same user & work -> conflict
        try {
            $service->createReservation(104, 6, 3, now: $now);
            $this->fail('Expected ReservationConflictException for duplicate reservation');
        } catch (ReservationConflictException) {
            $this->assertCount(1, $repo->reservations);
        }

        // 3. Work with available copies -> conflict
        try {
            $service->createReservation(101, 6, 1, now: $now);
            $this->fail('Expected ReservationConflictException when copies are available');
        } catch (ReservationConflictException) {
            $this->assertCount(1, $repo->reservations);
        }

        // 4. Suspended user -> ineligible
        try {
            $service->createReservation(104, 7, 3, now: $now);
            $this->fail('Expected ReservationIneligibleException for suspended user');
        } catch (ReservationIneligibleException) {
            $this->assertCount(1, $repo->reservations);
        }
    }

    #[Test]
    public function cancelling_ready_reservation_cascades_fifo_reassignment_or_releases_item(): void
    {
        $repo = new InMemoryReservationRepository(
            works: [104 => true],
            branches: [1 => 'Sede Lima Central', 3 => 'Sede Cusco'],
            users: [
                6 => ['id' => 6, 'name' => 'Lector A', 'suspended_until' => null],
                8 => ['id' => 8, 'name' => 'Lector C', 'suspended_until' => null],
            ],
            items: [
                20 => ['id' => 20, 'barcode' => 'CASA-C1', 'status' => 'reserved'],
            ],
            reservations: [
                1 => [
                    'id' => 1,
                    'work_id' => 104,
                    'work_title' => 'La Casa de los Espíritus',
                    'user_id' => 6,
                    'pickup_branch_id' => 3,
                    'pickup_branch_name' => 'Sede Cusco',
                    'item_id' => 20,
                    'item_barcode' => 'CASA-C1',
                    'status' => 'ready',
                    'queue_position' => null,
                ],
                2 => [
                    'id' => 2,
                    'work_id' => 104,
                    'work_title' => 'La Casa de los Espíritus',
                    'user_id' => 8,
                    'pickup_branch_id' => 1,
                    'pickup_branch_name' => 'Sede Lima Central',
                    'item_id' => null,
                    'item_barcode' => null,
                    'status' => 'pending',
                    'queue_position' => 1,
                ],
            ]
        );

        $notifications = [];
        $notifier = new class($notifications) implements NotifierInterface
        {
            public function __construct(private array &$log) {}

            public function notifyUser(string|int $userId, string $message, array $payload = []): bool
            {
                $this->log[] = ['user_id' => $userId, 'payload' => $payload];

                return true;
            }

            public function broadcast(string $channel, string $event, array $data = []): bool
            {
                return true;
            }
        };

        $events = [];
        $service = new ReservationService(
            $repo,
            $notifier,
            function (object $event) use (&$events): void {
                $events[] = $event;
            },
            holdHours: 48
        );

        $now = new DateTimeImmutable('2026-12-19 12:00:00+00:00');

        // 1. Cancel ready reservation #1 -> cascades to pending reservation #2 (Lector C)
        $cancelled1 = $service->cancelReservation(1, now: $now);
        $this->assertSame('cancelled', $cancelled1['status']);
        $this->assertSame('ready', $repo->reservations[2]['status']);
        $this->assertSame(20, $repo->reservations[2]['item_id']);
        $this->assertSame('reserved', $repo->items[20]['status']);
        $this->assertCount(1, $notifications);
        $this->assertSame(8, $notifications[0]['user_id']);
        $this->assertCount(1, $events);
        $this->assertInstanceOf(ReservationAssignedEvent::class, $events[0]);

        // 2. Cancel ready reservation #2 with empty queue -> releases item #20 back to 'available'
        $cancelled2 = $service->cancelReservation(2, now: $now);
        $this->assertSame('cancelled', $cancelled2['status']);
        $this->assertNull($cancelled2['reassigned_reservation']);
        $this->assertSame('available', $repo->items[20]['status']);
    }
}

class InMemoryReservationRepository implements ReservationRepositoryInterface
{
    private int $nextId = 10;

    public function __construct(
        public array $works = [],
        public array $branches = [],
        public array $users = [],
        public array $availableCountByWork = [],
        public array $items = [],
        public array $reservations = [],
        public array $activeLoansByUserWork = []
    ) {}

    public function transaction(callable $callback): mixed
    {
        return $callback();
    }

    public function listReservations(?string $status = null, string|int|null $userId = null, string|int|null $branchId = null): array
    {
        return array_values($this->reservations);
    }

    public function findById(string|int $reservationId): ?array
    {
        return $this->reservations[$reservationId] ?? null;
    }

    public function findByIdForUpdate(string|int $reservationId): ?array
    {
        return $this->findById($reservationId);
    }

    public function workExists(string|int $workId): bool
    {
        return isset($this->works[$workId]);
    }

    public function branchExists(string|int $branchId): bool
    {
        return isset($this->branches[$branchId]);
    }

    public function findUserById(string|int $userId): ?array
    {
        return $this->users[$userId] ?? null;
    }

    public function countAvailableItemsForWork(string|int $workId): int
    {
        return (int) ($this->availableCountByWork[$workId] ?? 0);
    }

    public function userHasActiveReservationForWork(string|int $userId, string|int $workId): bool
    {
        foreach ($this->reservations as $r) {
            if ($r['user_id'] == $userId && $r['work_id'] == $workId && in_array($r['status'], ['pending', 'ready'], true)) {
                return true;
            }
        }

        return false;
    }

    public function countUserActiveReservations(string|int $userId): int
    {
        $count = 0;
        foreach ($this->reservations as $r) {
            if ($r['user_id'] == $userId && in_array($r['status'], ['pending', 'ready'], true)) {
                $count++;
            }
        }

        return $count;
    }

    public function userHasActiveLoanForWork(string|int $userId, string|int $workId): bool
    {
        return ! empty($this->activeLoansByUserWork["{$userId}:{$workId}"]);
    }

    public function createReservation(array $data): array
    {
        $id = $this->nextId++;
        $pendingCount = 0;
        foreach ($this->reservations as $r) {
            if ($r['work_id'] == $data['work_id'] && $r['status'] === 'pending') {
                $pendingCount++;
            }
        }

        $record = array_merge($data, [
            'id' => $id,
            'queue_position' => $pendingCount + 1,
        ]);
        $this->reservations[$id] = $record;

        return $record;
    }

    public function cancelReservation(string|int $reservationId, DateTimeInterface $cancelledAt): bool
    {
        if (! isset($this->reservations[$reservationId])) {
            return false;
        }
        $this->reservations[$reservationId]['status'] = 'cancelled';
        $this->reservations[$reservationId]['cancelled_at'] = $cancelledAt->format(DateTimeInterface::ATOM);

        return true;
    }

    public function assignItemToNextEligibleReservation(
        string|int $workId,
        string|int $itemId,
        DateTimeInterface $assignedAt,
        DateTimeInterface $expiresAt
    ): ?array {
        foreach ($this->reservations as $id => $r) {
            if ($r['work_id'] == $workId && $r['status'] === 'pending') {
                $this->reservations[$id]['status'] = 'ready';
                $this->reservations[$id]['item_id'] = (int) $itemId;
                $this->reservations[$id]['item_barcode'] = $this->items[$itemId]['barcode'] ?? null;
                $this->reservations[$id]['assigned_at'] = $assignedAt->format(DateTimeInterface::ATOM);
                $this->reservations[$id]['expires_at'] = $expiresAt->format(DateTimeInterface::ATOM);

                return $this->reservations[$id];
            }
        }

        return null;
    }

    public function releaseItemToAvailable(string|int $itemId): bool
    {
        if (! isset($this->items[$itemId])) {
            return false;
        }
        $this->items[$itemId]['status'] = 'available';

        return true;
    }
}
