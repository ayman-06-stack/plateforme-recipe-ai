<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class PreferenceController extends Controller
{
    public function index() { return auth()->user()->preferences; }

    public function store(Request $request)
    {
        return auth()->user()->preferences()->create(
            $request->validate([
                'ingredient_name' => 'required|string',
                'type' => 'required|in:dislike,allergy'
            ])
        );
    }

    public function destroy($id)
    {
        auth()->user()->preferences()->where('id', $id)->delete();
        return response()->json(['message' => 'Deleted']);
    }
}
