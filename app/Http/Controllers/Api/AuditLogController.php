<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth:sanctum']);
        $this->middleware(['role:admin,manager']);
    }

    public function index(Request $request)
    {
        $logs = AuditLog::with('user:id,name,email')
            ->when($request->user_id, function ($query, $userId) {
                return $query->where('user_id', $userId);
            })
            ->when($request->action, function ($query, $action) {
                return $query->where('action', $action);
            })
            ->when($request->model_type, function ($query, $modelType) {
                return $query->where('model_type', $modelType);
            })
            ->when($request->date_from, function ($query, $dateFrom) {
                return $query->whereDate('created_at', '>=', $dateFrom);
            })
            ->when($request->date_to, function ($query, $dateTo) {
                return $query->whereDate('created_at', '<=', $dateTo);
            })
            ->orderBy('created_at', 'desc')
            ->paginate(50);

        return response()->json([
            'success' => true,
            'data' => $logs
        ]);
    }

    public function userActivity($userId)
    {
        $logs = AuditLog::with('user:id,name,email')
            ->where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $logs
        ]);
    }

    public function stats()
    {
        $stats = [
            'total_actions' => AuditLog::count(),
            'unique_users' => AuditLog::distinct('user_id')->count('user_id'),
            'today_actions' => AuditLog::whereDate('created_at', today())->count(),
            'login_actions' => AuditLog::where('action', 'login')->count(),
            'product_views' => AuditLog::where('action', 'product_viewed')->count(),
            'products_created' => AuditLog::where('action', 'product_created')->count(),
        ];

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }
}