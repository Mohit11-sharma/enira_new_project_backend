<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;

class UploadController extends Controller
{
    public function uploadImage(Request $request)
    {
        $request->validate([
            'image' => 'required|image|max:5120', // max 5MB
        ]);

        // Get uploaded file
        $file = $request->file('image');

        // Generate a browser-safe unique filename
        $extension = $file->getClientOriginalExtension();
        $filename = uniqid('image_', true) . ($extension ? '.' . $extension : '');

        // Store on Laravel's public disk: storage/app/public/upload
        $path = $file->storeAs('upload', $filename, 'public');

        // Public URL after running: php artisan storage:link
        $url = url(Storage::url($path));

        return response()->json([
            'success' => true,
            'url' => $url,
            'path' => $path,
        ]);
    }
}
