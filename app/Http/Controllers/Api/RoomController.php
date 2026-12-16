<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\RoomResource;
use App\Models\Room;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class RoomController extends Controller
{
    use ApiResponse;

    // GET /rooms?search=deluxe&type=standard&max_price=2000&check_in=...&check_out=...
    public function index(Request $request)
    {
        $f = $request->validate([
            'search'    => ['nullable', 'string', 'max:50'],
            'type'      => ['nullable', 'string', 'max:30'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'check_in'  => ['nullable', 'date', 'required_with:check_out'],
            'check_out' => ['nullable', 'date', 'after:check_in', 'required_with:check_in'],
        ]);

        $rooms = Room::query()
            ->where('status', 'available')
            ->when($f['search'] ?? null, fn ($q, $s) => $q->where(
                fn ($q) => $q->where('room_number', 'like', "%{$s}%")
                             ->orWhere('room_type', 'like', "%{$s}%")
            ))
            ->when($f['type'] ?? null, fn ($q, $t) => $q->where('room_type', $t))
            ->when($f['max_price'] ?? null, fn ($q, $p) => $q->where('price_per_night', '<=', $p))
            // Hide rooms already booked on the chosen dates
            ->when(isset($f['check_in'], $f['check_out']), fn ($q) => $q->whereDoesntHave(
                'reservations',
                fn ($r) => $r->whereIn('status', ['pending', 'confirmed'])
                             ->where('check_in', '<', $f['check_out'])
                             ->where('check_out', '>', $f['check_in'])
            ))
            ->orderBy('price_per_night')
            ->get();

        return $this->success(RoomResource::collection($rooms));
    }

    public function show(string $room)
    {
        return $this->success(new RoomResource(Room::findOrFail($room)));
    }
}