<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    use ApiResponse;

    private const METHODS = ['cash' => 'Cash', 'card' => 'Card', 'gcash' => 'GCash'];

    // POST /reservations/{id}/payments
    public function store(Request $request, string $reservation)
    {
        // Only the owner can pay. Anyone else gets 404.
        $found = $request->user()->reservations()->findOrFail($reservation);

        $data = $request->validate([
            'payment_method' => ['required', Rule::in(array_keys(self::METHODS))],
            'amount'         => ['required', 'numeric', 'min:1'],
        ]);

        [$payment, $remaining] = DB::transaction(function () use ($found, $data) {
            $locked = Reservation::lockForUpdate()->findOrFail($found->id);

            if ($locked->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'amount' => 'This reservation was cancelled, so it can no longer be paid.',
                ]);
            }

            $paid    = (float) $locked->payments()->where('status', 'paid')->sum('amount');
            $balance = round((float) $locked->total_amount - $paid, 2);
            $amount  = round((float) $data['amount'], 2);

            if ($balance <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'This reservation is already paid in full.',
                ]);
            }

            if ($amount > $balance) {
                throw ValidationException::withMessages([
                    'amount' => 'The amount is more than the balance of ₱' . number_format($balance, 2) . '.',
                ]);
            }

            $payment = $locked->payments()->create([
                'amount'         => $amount,
                'payment_method' => $data['payment_method'],
                'status'         => 'paid',                               // demo: always succeeds
                'transaction_id' => 'TMP-' . strtoupper(Str::random(10)),  // demo reference number
            ]);

            $remaining = round($balance - $amount, 2);

            if ($remaining <= 0) {
                $locked->update(['status' => 'confirmed']);
            }

            return [$payment, $remaining];
        });

        $message = 'Payment of ₱' . number_format($payment->amount, 2)
            . ' received via ' . self::METHODS[$payment->payment_method] . '. '
            . ($remaining > 0
                ? 'Remaining balance: ₱' . number_format($remaining, 2) . '.'
                : 'Your reservation is paid in full and confirmed.');

        return $this->success([
            'payment'     => new PaymentResource($payment),
            'reservation' => new ReservationResource($found->fresh(['room', 'payments', 'services'])),
        ], $message, 201);
    }
}