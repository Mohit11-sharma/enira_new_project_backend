<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DocumentRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class DocumentRequestController extends Controller
{
    /**
     * Get all document requests with pagination and filtering
     */
    public function index(Request $request)
    {
        $query = DocumentRequest::query();

        // Filter by status if provided
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Pagination
        $perPage = $request->get('per_page', 10);
        $requests = $query->paginate($perPage);

        return response()->json($requests);
    }

    /**
     * Get statistics
     */
    public function stats()
    {
        $stats = [
            'total' => DocumentRequest::count(),
            'pending' => DocumentRequest::where('status', 'pending')->count(),
            'approved' => DocumentRequest::where('status', 'approved')->count(),
            'declined' => DocumentRequest::where('status', 'declined')->count(),
        ];

        return response()->json($stats);
    }

    /**
     * Get a single document request
     */
    public function show($id)
    {
        $request = DocumentRequest::findOrFail($id);
        return response()->json($request);
    }

    /**
     * Create a new document request (public form submission)
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:20',
            'message' => 'nullable|string|max:1000',
            'requested_documents' => 'required|array|min:1',
            'requested_documents.*' => 'string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $documentRequest = DocumentRequest::create([
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'message' => $request->message,
                'requested_documents' => json_encode($request->requested_documents),
                'status' => 'pending',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Document request submitted successfully',
                'data' => $documentRequest
            ], 201);
        } catch (\Exception $e) {
            Log::error('Error creating document request: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to submit request'
            ], 500);
        }
    }

    /**
     * Approve a document request
     */
    public function approve($id)
    {
        try {
            $request = DocumentRequest::findOrFail($id);
            
            // Approve the request
            $request->status = 'approved';
            $request->approved_at = now();
            $request->save();

            // Check for files but don't fail if missing
            $missingFiles = [];
            $availableFiles = [];
            $requestedDocs = is_string($request->requested_documents) 
                ? json_decode($request->requested_documents, true) 
                : $request->requested_documents;

            if (is_array($requestedDocs)) {
                foreach ($requestedDocs as $docId) {
                    $filename = $this->getFilenameForDocument($docId);
                    
                    if ($filename) {
                        $filePath = public_path('files/' . $filename);
                        
                        if (file_exists($filePath)) {
                            $availableFiles[] = [
                                'id' => $docId,
                                'filename' => $filename
                            ];
                        } else {
                            $missingFiles[] = [
                                'id' => $docId,
                                'expected_filename' => $filename
                            ];
                        }
                    }
                }
            }

            // Always return success if approval worked
            return response()->json([
                'success' => true,
                'message' => 'Request approved successfully.',
                'data' => $request,
                'files_info' => [
                    'available' => $availableFiles,
                    'missing' => $missingFiles,
                    'has_missing' => !empty($missingFiles),
                    'total_requested' => count($requestedDocs ?? []),
                    'total_available' => count($availableFiles)
                ]
            ], 200); // Always return 200 on successful approval

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Document request not found'
            ], 404);
        } catch (\Exception $e) {
            Log::error('Error approving request: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to approve request: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Decline a document request
     */
    public function decline(Request $request, $id)
    {
        try {
            $documentRequest = DocumentRequest::findOrFail($id);
            
            $documentRequest->status = 'declined';
            $documentRequest->declined_reason = $request->input('reason', '');
            $documentRequest->save();

            return response()->json([
                'success' => true,
                'message' => 'Request declined successfully',
                'data' => $documentRequest
            ]);
        } catch (\Exception $e) {
            Log::error('Error declining request: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to decline request'
            ], 500);
        }
    }

    /**
     * Delete a document request
     */
    public function destroy($id)
    {
        try {
            $request = DocumentRequest::findOrFail($id);
            $request->delete();

            return response()->json([
                'success' => true,
                'message' => 'Request deleted successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error deleting request: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete request'
            ], 500);
        }
    }

    /**
     * Map document IDs to their actual filenames
     */
    private function getFilenameForDocument($docId)
    {
        $fileMap = [
            'pan' => 'pan.pdf',
            'niti' => 'NITI-AAYOG-DARPAN.pdf',
            'udyam' => 'UDYAM12.pdf',
            'registrar' => 'BRL.pdf',
            'spice' => 'Certificate-of-Incorporation-SPICE-Part B_Approval-Letter_AA7811796-enira.pdf',
            'inc31' => 'INC-31-1-13657187089-(AOA)-F-S-ENIRA.pdf',
            'inc13' => 'INC-13-1-13657187099-(MOA)-F-S-ENIRA.pdf',
            'tan' => 'Tax-Deduction-Account-Number-TAN-ENIRA.PDF',
            'cert80g' => '80G-Certificate-Enira.pdf',
            'cert12a' => '12A-Certificate-Enira.pdf'
        ];
        
        return $fileMap[$docId] ?? null;
    }
}
