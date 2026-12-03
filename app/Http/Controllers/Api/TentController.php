<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tent;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\Booking;

class TentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Tent::query();

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('capacity')) {
            $query->where('capacity', '>=', (int) $request->capacity);
        }
        if ($request->filled('location')) {
            $query->where('location', 'like', '%'.$request->string('location').'%');
        }

        $tents = $query->latest()->get();
        if ($request->filled('start_date') && $request->filled('end_date')) {
            $startDate = $request->date('start_date');
            $endDate = $request->date('end_date');
            $tents = $tents->filter(function (Tent $tent) use ($startDate, $endDate) {
                $overlapCount = Booking::where('tent_id', $tent->id)
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->where('start_date', '<=', $endDate)
                    ->where('end_date', '>=', $startDate)
                    ->count();
                return $overlapCount < $tent->stock_total;
            })->values();
        }

        return response()->json($tents);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:120'],
            'capacity' => ['required', 'integer', 'min:1'],
            'price_per_day' => ['required', 'numeric', 'min:0'],
            'stock_total' => ['required', 'integer', 'min:0'],
            'stock_available' => ['required', 'integer', 'min:0', 'lte:stock_total'],
            'status' => ['sometimes', Rule::in(['available', 'booked'])],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        if ($request->hasFile('image')) {
            $validated['image_url'] = '/storage/'.$request->file('image')->store('tents', 'public');
        }
        unset($validated['image']);

        return response()->json(Tent::create($validated), 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Tent $tent)
    {
        return response()->json($tent);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Tent $tent)
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:120'],
            'capacity' => ['sometimes', 'integer', 'min:1'],
            'price_per_day' => ['sometimes', 'numeric', 'min:0'],
            'stock_total' => ['sometimes', 'integer', 'min:0'],
            'stock_available' => ['sometimes', 'integer', 'min:0', 'lte:stock_total'],
            'status' => ['sometimes', Rule::in(['available', 'booked'])],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        if ($request->hasFile('image')) {
            $validated['image_url'] = '/storage/'.$request->file('image')->store('tents', 'public');
        }
        unset($validated['image']);

        $tent->update($validated);
        return response()->json($tent);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Tent $tent)
    {
        $tent->delete();
        return response()->json(['message' => 'Tenda berhasil dihapus']);
    }
}
