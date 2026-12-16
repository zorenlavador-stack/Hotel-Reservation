<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\RoomResource;
use App\Models\Room;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RoomController extends Controller
{
    use ApiResponse;

    private const TYPES    = ['standard', 'deluxe', 'luxury'];
    private const STATUSES = ['available', 'maintenance'];

    // GET /admin/rooms: every room, including the ones under maintenance
    public function index()
    {
        return $this->success(RoomResource::collection(Room::orderBy('room_number')->get()));
    }

    // POST /admin/rooms
    public function store(Request $request)
    {
        $data = $request->validate([
            'room_number'     => ['required', 'string', 'max:10', 'unique:rooms,room_number'],
            'room_type'       => ['required', Rule::in(self::TYPES)],
            'price_per_night' => ['required', 'numeric', 'min:1', 'max:100000'],
            'status'          => ['nullable', Rule::in(self::STATUSES)],
        ]);

        $room = Room::create($data);

        return $this->success(new RoomResource($room->refresh()), 'Room created.', 201);
    }

    // PUT /admin/rooms/{room}
    public function update(Request $request, string $room)
    {
        $found = Room::findOrFail($room);

        $data = $request->validate([
            'room_number'     => ['sometimes', 'string', 'max:10', Rule::unique('rooms', 'room_number')->ignore($found->id)],
            'room_type'       => ['sometimes', Rule::in(self::TYPES)],
            'price_per_night' => ['sometimes', 'numeric', 'min:1', 'max:100000'],
            'status'          => ['sometimes', Rule::in(self::STATUSES)],
        ]);

        $found->update($data);

        return $this->success(new RoomResource($found->refresh()), 'Room updated.');
    }

    // DELETE /admin/rooms/{room}
    public function destroy(string $room)
    {
        $found = Room::findOrFail($room);

        // A room with booking history stays, so past reservations keep their data
        if ($found->reservations()->exists()) {
            return $this->error('This room has reservations. Set its status to maintenance instead.', 409);
        }

        $found->delete();

        return $this->success(null, 'Room deleted.');
    }

    // POST /admin/rooms/{room}/photo
    public function uploadPhoto(Request $request, string $room)
    {
        $found = Room::findOrFail($room);

        $validator = Validator::make($request->all(), [
            'photo' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',                    // checked against the real file content, not just the name
                'max:2048',                                   // 2 MB
                'dimensions:max_width=4000,max_height=4000',
            ],
        ]);

        if ($validator->fails()) {
            // Suspicious: someone tried to upload a file that is not an allowed image
            Log::channel('security')->warning('Rejected file upload', [
                'user_id' => $request->user()->id,
                'ip'      => $request->ip(),
                'file'    => Str::limit($request->file('photo')?->getClientOriginalName() ?? 'none', 80),
                'errors'  => $validator->errors()->keys(),
            ]);

            throw new ValidationException($validator);
        }

        // store() gives the file a random name, so the user cannot choose its name or folder
        $path = $request->file('photo')->store('rooms', 'public');

        if ($found->photo) {
            Storage::disk('public')->delete($found->photo); // remove the old photo of this room
        }

        $found->photo = $path;
        $found->save();

        return $this->success(new RoomResource($found->refresh()), 'Photo uploaded.');
    }
}
