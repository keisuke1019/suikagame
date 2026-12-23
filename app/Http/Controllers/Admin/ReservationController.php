<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateReservationStatusRequest;
use App\Models\Reservation;
use App\Services\CafeteriaSchedule;
use App\Services\ReservationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReservationController extends Controller
{
    public function __construct(
        private readonly ReservationService $reservations,
        private readonly CafeteriaSchedule $schedule,
    ) {
    }

    /**
     * 日付別の予約状況（スロット集計 + 一覧）.
     */
    public function index(Request $request): View
    {
        $date = $this->resolveDate($request->query('date'));
        $status = $request->query('status');

        $validStatus = ReservationStatus::tryFrom((string) $status);

        $reservations = Reservation::query()
            ->with(['user', 'items.menuItem'])
            ->where('pickup_date', $date)
            ->when($validStatus !== null, fn ($query) => $query->where('status', $validStatus->value))
            ->orderBy('pickup_slot')
            ->orderBy('id')
            ->get();

        return view('admin.reservations.index', [
            'date' => $date,
            'status' => $validStatus,
            'availability' => $this->reservations->availability($date),
            'itemAvailability' => $this->reservations->itemAvailability($date),
            'reservations' => $reservations,
            'groupedBySlot' => $reservations->groupBy('pickup_slot'),
            'statusOptions' => ReservationStatus::options(),
            'minDate' => $this->schedule->earliestDate(),
            'maxDate' => $this->schedule->latestDate(),
            'totalQuantity' => (int) $reservations
                ->reject(fn (Reservation $reservation) => $reservation->status === ReservationStatus::Cancelled)
                ->sum(fn (Reservation $reservation) => $reservation->totalQuantity()),
        ]);
    }

    public function updateStatus(UpdateReservationStatusRequest $request, Reservation $reservation): RedirectResponse
    {
        $this->authorize('updateStatus', $reservation);

        $target = $request->status();

        $this->reservations->updateStatus($reservation, $target);

        return redirect()
            ->route('admin.reservations.index', ['date' => $reservation->pickup_date->toDateString()])
            ->with('status', "予約 {$reservation->code} を「{$target->label()}」に変更しました。");
    }

    private function resolveDate(mixed $date): string
    {
        if (! is_string($date) || ! strtotime($date)) {
            return $this->schedule->earliestDate();
        }

        $normalized = date('Y-m-d', strtotime($date));

        return match (true) {
            $normalized < $this->schedule->earliestDate() => $this->schedule->earliestDate(),
            $normalized > $this->schedule->latestDate() => $this->schedule->latestDate(),
            default => $normalized,
        };
    }
}
