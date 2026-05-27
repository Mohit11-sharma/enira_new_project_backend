<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class TeamMemberController extends Controller
{
    // List all managers
    public function index()
    {
        $managers = User::where('role', 'manager')->get();
        return response()->json(['success' => true, 'data' => $managers]);
    }

    // Get manager by ID
    public function show($id)
    {
        $manager = User::where('role', 'manager')->findOrFail($id);
        return response()->json(['success' => true, 'data' => $manager]);
    }

    // Update manager
    public function update(Request $request, $id)
    {
        $manager = User::where('role', 'manager')->findOrFail($id);
        $manager->update($request->only(['name', 'email', 'phone', 'address', 'photo']));
        return response()->json(['success' => true, 'data' => $manager]);
    }

    // Delete manager
    public function destroy($id)
    {
        $manager = User::where('role', 'manager')->findOrFail($id);
        $manager->delete();
        return response()->json(['success' => true]);
    }
}