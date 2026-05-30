<?php

namespace App\Http\Controllers;
use App\Models\Ingredient;
use Illuminate\Http\Request;

class IngredientController extends Controller
{
    public function index() { 
        return auth()->user()->ingredients; 
    }

    public function store(Request $request)
    {
        return auth()->user()->ingredients()->create(
            $request->validate(['name' => 'required|string'])
        );
    }

    public function update(Request $request, $id)
    {
        $data = $request->validate(['name' => 'required|string']);
        
        $ingredient = auth()->user()->ingredients()->findOrFail($id);
        $ingredient->update($data);
        
        return $ingredient;
    }

    public function destroy($id)
    {
        auth()->user()->ingredients()->where('id', $id)->delete();
        return response()->json(['message' => 'Deleted']);
    }
}