<?php
// app/Http/Controllers/PdfController.php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class PdfController extends Controller
{
    /**
     * Get PDF file (public access)
     */
    public function getPdf(Request $request)
    {
        try {
            // Define the PDF file path
            $fileName = '13-Enira-Project-Report.pdf';
            $filePath = storage_path('app/private/documents/' . $fileName);
            
            // Check if file exists
            if (!file_exists($filePath)) {
                return response()->json([
                    'error' => 'Document not found'
                ], 404);
            }

            // Log access (optional)
            Log::info('PDF accessed', [
                'file' => $fileName,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent()
            ]);

            // Return the PDF file
            return response()->file($filePath, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $fileName . '"',
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0'
            ]);

        } catch (\Exception $e) {
            Log::error('PDF access error: ' . $e->getMessage());
            
            return response()->json([
                'error' => 'Failed to load document'
            ], 500);
        }
    }

    /**
     * Get PDF file (secure access with authentication)
     */
    public function getSecurePdf(Request $request)
    {
        try {
            // Get authenticated user
            $user = $request->user();
            
            if (!$user) {
                return response()->json([
                    'error' => 'Unauthorized access'
                ], 401);
            }

            // Optional: Check user permissions
            // if (!$user->hasPermission('view_documents')) {
            //     return response()->json(['error' => 'Insufficient permissions'], 403);
            // }

            $fileName = $request->query('file', '13-Enira-Project-Report.pdf');
            
            // Sanitize filename and check against allowed files
            $fileName = basename($fileName);
            $allowedFiles = [
                '13-Enira-Project-Report.pdf',
                // Add other allowed files here
            ];

            if (!in_array($fileName, $allowedFiles)) {
                return response()->json([
                    'error' => 'File not allowed'
                ], 403);
            }

            $filePath = storage_path('app/private/documents/' . $fileName);

            if (!file_exists($filePath)) {
                return response()->json([
                    'error' => 'Document not found'
                ], 404);
            }

            // Log secure access
            Log::info('Secure PDF accessed', [
                'file' => $fileName,
                'user_id' => $user->id,
                'user_email' => $user->email,
                'ip' => $request->ip()
            ]);

            return response()->file($filePath, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $fileName . '"',
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0'
            ]);

        } catch (\Exception $e) {
            Log::error('Secure PDF access error: ' . $e->getMessage());
            
            return response()->json([
                'error' => 'Failed to load document'
            ], 500);
        }
    }
}