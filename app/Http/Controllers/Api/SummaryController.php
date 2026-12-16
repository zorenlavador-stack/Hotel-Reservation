<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class SummaryController extends Controller
{
    use ApiResponse;

    // GET /summary: a normal user sees their own numbers, an admin sees everyone's
    public function show(Request $request)
    {
        $user = $request->user();

        $reservations = ($user->isAdmin() ? Reservation::query() : $user->reservations())
            ->with('payments')
            ->get();

        $active = $reservations->whereIn('status', ['pending', 'confirmed']);

        $data = [
            'is_admin'    => $user->isAdmin(),
            'total'       => $reservations->count(),
            'pending'     => $reservations->where('status', 'pending')->count(),
            'confirmed'   => $reservations->where('status', 'confirmed')->count(),
            'cancelled'   => $reservations->where('status', 'cancelled')->count(),
            'upcoming'    => $active->filter(fn ($r) => $r->check_in->gte(today()))->count(),
            'total_paid'  => (float) $reservations->sum(fn ($r) => $r->amount_paid),
            'balance_due' => (float) $active->sum(fn ($r) => $r->balance),
        ];

        if ($user->isAdmin()) {
            $data['rooms'] = Room::count();
            $data['users'] = User::count();
        }

        return $this->success($data);
    }
}