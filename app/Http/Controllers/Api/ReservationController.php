<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\Service;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReservationController extends Controller
{
    use ApiResponse;

    private const WITH = ['room', 'payments', 'services'];

    // GET /reservations: users see their own, admins see everyone's
    public function index(Request $request)
    {
        $user  = $request->user();
        $query = $user->isAdmin()
            ? Reservation::with([...self::WITH, 'user'])
            : $user->reservations()->with(self::WITH);

        return $this->success(ReservationResource::collection($query->latest()->get()));
    }

    // GET /reservations/{id}
    public function show(Request $request, string $reservation)
    {
        $found = $this->accessible($request, $reservation)->load(self::WITH);

        return $this->success(new ReservationResource($found));
    }

    // POST /reservations
    public function store(Request $request)
    {
        $data = $request->validate([
            'room_id'    => ['required', Rule::exists('rooms', 'id')->where('status', 'available')],
            'check_in'   => ['required', 'date', 'after_or_equal:today'],
            'check_out'  => ['required', 'date', 'after:check_in'],
            'services'   => ['nullable', 'array'],
            'services.*' => ['exists:services,id'],
        ]);

        $reservation = DB::transaction(function () use ($request, $data) {
            // Lock the room row, then refuse overlapping dates
            $room = Room::lockForUpdate()->findOrFail($data['room_id']);

            $taken = $room->reservations()
                ->whereIn('status', ['pending', 'confirmed'])
                ->where('check_in', '<', $data['check_out'])
                ->where('check_out', '>', $data['check_in'])
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'room_id' => 'That room is already booked for those dates.',
                ]);
            }

            $nights   = (int) Carbon::parse($data['check_in'])->diffInDays(Carbon::parse($data['check_out']));
            $services = Service::whereIn('id', $data['services'] ?? [])->get();
            $total    = ($nights * $room->price_per_night) + $services->sum('price');

            $reservation = $request->user()->reservations()->create([
                'room_id'      => $room->id,
                'check_in'     => $data['check_in'],
                'check_out'    => $data['check_out'],
                'status'       => 'pending',
                'total_amount' => $total,
            ]);

            $reservation->services()->attach(
                $services->mapWithKeys(fn ($s) => [$s->id => ['quantity' => 1, 'price' => $s->price]])->all()
            );

            return $reservation;
        });

        return $this->success(
            new ReservationResource($reservation->load(self::WITH)),
            'Reservation created.',
            201
        );
    }

    // POST /reservations/{id}/cancel
    public function cancel(Request $request, string $reservation)
    {
        $found = $this->accessible($request, $reservation);

        $refunded = DB::transaction(function () use ($found) {
            $locked = Reservation::lockForUpdate()->findOrFail($found->id);

            if ($locked->status === 'cancelled') {
                return null;
            }

            if (! $locked->canBeCancelled()) {
                throw ValidationException::withMessages([
                    'reservation' => 'This reservation can no longer be cancelled.',
                ]);
            }

            $paid = (float) $locked->payments()->where('status', 'paid')->sum('amount');

            // Demo: payments are only marked as refunded
            $locked->payments()->where('status', 'paid')->update(['status' => 'refunded']);
            $locked->update(['status' => 'cancelled']);

            return $paid;
        });

        if ($refunded === null) {
            return $this->error('This reservation is already cancelled.', 409);
        }

        $message = 'Reservation cancelled.'
            . ($refunded > 0 ? ' Payments of ₱' . number_format($refunded, 2) . ' were marked as refunded (demo).' : '');

        return $this->success(new ReservationResource($found->fresh(self::WITH)), $message);
    }

    // IDOR protection: a normal user can only reach their own reservations.
    // Someone else's id returns 404, so the id's existence is not revealed.
    private function accessible(Request $request, string $id): Reservation
    {
        $query = $request->user()->isAdmin()
            ? Reservation::query()
            : $request->user()->reservations();

        return $query->findOrFail($id);
    }
}