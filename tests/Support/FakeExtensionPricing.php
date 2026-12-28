<?php

namespace Lodgekit\Tests\Support;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Lodgekit\Contracts\ReservationPricing;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\RoomType;
use Lodgekit\ReservationChange;

/**
 * A small extension that prices nights differently: the first night of a stay costs double, and a quote adds
 * one minor unit per person. It keeps each total in a table of its own.
 */
class FakeExtensionPricing implements ReservationPricing
{
    /**
     * @var list<ReservationChange>
     */
    public array $changes = [];

    /**
     * Runs after the extension has written its own data.
     *
     * @var (Closure(ReservationChange): void)|null
     */
    public ?Closure $afterSaving = null;

    /**
     * @var array<int, int> totals by reservation id
     */
    private array $totals = [];

    /**
     * Binds the extension in place of the default pricing, as its service provider would.
     */
    public static function install(): self
    {
        // A temporary table: creating it does not end the test's transaction on MySQL
        Schema::create('extension_totals', function (Blueprint $table): void {
            $table->temporary();
            $table->unsignedBigInteger('reservation_id')->primary();
            $table->unsignedBigInteger('total');
        });

        $pricing = new self;
        app()->instance(ReservationPricing::class, $pricing);

        return $pricing;
    }

    public function total(Reservation $reservation): int
    {
        return $this->totals[$reservation->id] ?? $this->storedTotal($reservation->id) ?? $this->price($reservation);
    }

    public function load(Collection $reservations): void
    {
        $stored = DB::table('extension_totals')
            ->whereIn('reservation_id', $reservations->modelKeys())
            ->pluck('total', 'reservation_id');

        foreach ($reservations as $reservation) {
            $this->totals[$reservation->id] = (int) ($stored[$reservation->id] ?? $this->price($reservation));
        }
    }

    public function quote(RoomType $roomType, CarbonImmutable $arrival, CarbonImmutable $departure, ?int $adults = null, int $children = 0): int
    {
        $nights = (int) $arrival->diffInDays($departure);

        return $roomType->base_price * ($nights + 1) + ($adults ?? 0) + $children;
    }

    public function reservationSaved(ReservationChange $change): void
    {
        $this->changes[] = $change;

        DB::table('extension_totals')->updateOrInsert(
            ['reservation_id' => $change->after->id],
            ['total' => $this->price($change->after)],
        );
        unset($this->totals[$change->after->id]);

        if ($this->afterSaving instanceof Closure) {
            ($this->afterSaving)($change);
        }
    }

    /**
     * The number of totals the extension has stored.
     */
    public function storedCount(): int
    {
        return DB::table('extension_totals')->count();
    }

    private function storedTotal(int $reservationId): ?int
    {
        $total = DB::table('extension_totals')->where('reservation_id', $reservationId)->value('total');

        return $total === null ? null : (int) $total;
    }

    private function price(Reservation $reservation): int
    {
        return $reservation->nightly_rate * ($reservation->nights + 1);
    }
}
