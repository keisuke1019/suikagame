<?php

namespace App\Http\Controllers;

use App\Enums\ReservationStatus;
use App\Http\Requests\StoreReservationRequest;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Services\CafeteriaSchedule;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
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
     * 自分の予約一覧（今後の予約 / 履歴）.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        $upcoming = $user->upcomingReservations()
            ->with('items.menuItem')
            ->get();

        $history = $user->reservations()
            ->with('items.menuItem')
            ->whereNotIn('status', [
                ReservationStatus::Pending->value,
                ReservationStatus::Confirmed->value,
            ])
            ->orderByDesc('pickup_date')
            ->orderByDesc('pickup_slot')
            ->limit(20)
            ->get();

        return view('reservations.index', [
            'upcoming' => $upcoming,
            'history' => $history,
        ]);
    }

    /**
     * 予約作成フォーム（Vue でマウント）.
     */
    public function create(Request $request): View
    {
        $date = $this->resolveDate($request->query('date'));

        return view('reservations.create', [
            'menuItems' => MenuItem::query()
                ->active()
                ->orderBy('category')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),
            'selectedDate' => $date,
            'availability' => $this->reservations->availability($date),
            'itemAvailability' => $this->reservations->itemAvailability($date),
            'minDate' => $this->schedule->earliestDate(),
            'maxDate' => $this->schedule->latestDate(),
            'maxItems' => (int) config('cafeteria.max_items_per_reservation'),
            'maxQuantity' => (int) config('cafeteria.max_quantity_per_item'),
        ]);
    }

    /**
     * 指定日付のスロット別残枠（Vue 用 JSON）.
     */
    public function availability(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => [
                'required',
                'date',
                'after_or_equal:'.$this->schedule->earliestDate(),
                'before_or_equal:'.$this->schedule->latestDate(),
            ],
        ], [
            'date.required' => '日付を指定してください。',
            'date.after_or_equal' => '日付が予約可能な期間より過去です。',
            'date.before_or_equal' => '日付が予約可能な期間を越えています。',
        ]);

        $date = $this->resolveDate($validated['date']);

        return response()->json([
            'date' => $date,
            'capacity' => $this->schedule->capacity(),
            'availability' => $this->reservations->availability($date),
            'items' => $this->reservations->itemAvailability($date),
        ]);
    }

    public function store(StoreReservationRequest $request): RedirectResponse
    {
        $reservation = $this->reservations->create($request->user(), $request->validated());

        return redirect()
            ->route('reservations.show', $reservation)
            ->with('status', "予約を受け付けました。予約番号: {$reservation->code}");
    }

    public function show(Request $request, Reservation $reservation): View
    {
        $this->authorize('view', $reservation);

        $reservation->load(['items.menuItem', 'user']);

        return view('reservations.show', [
            'reservation' => $reservation,
            'canCancel' => $request->user()->can('cancel', $reservation)
                && $reservation->status !== ReservationStatus::Cancelled
                && $this->schedule->isCancellable($reservation),
            'cancelDeadline' => $this->schedule->cancelDeadline(
                $reservation->pickup_date->toDateString(),
                $reservation->pickup_slot,
            ),
        ]);
    }

    public function cancel(Request $request, Reservation $reservation): RedirectResponse
    {
        $this->authorize('cancel', $reservation);

        $this->reservations->cancel($reservation);

        return redirect()
            ->route('reservations.index')
            ->with('status', "予約 {$reservation->code} をキャンセルしました。");
    }

    /**
     * クエリの date を予約可能範囲に収めて返す.
     */
    private function resolveDate(mixed $date): string
    {
        if (! is_string($date) || ! strtotime($date)) {
            return $this->schedule->earliestDate();
        }

        $normalized = date('Y-m-d', strtotime($date));

        if ($normalized < $this->schedule->earliestDate()) {
            return $this->schedule->earliestDate();
        }

        if ($normalized > $this->schedule->latestDate()) {
            return $this->schedule->latestDate();
        }

        return $normalized;
    }
}
