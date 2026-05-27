<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        // Check if photo is a URL or file upload
        $photoValidationRule = 'nullable';
        
        if ($request->hasFile('photo')) {
            // It's a file upload
            $photoValidationRule = 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048';
        } elseif ($request->filled('photo')) {
            // It's a URL string
            $photoValidationRule = 'nullable|string|url';
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'photo' => $photoValidationRule,
            'password' => 'required|string|min:8|confirmed',
            'role' => 'nullable|in:user,admin,manager'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors()
            ], 422);
        }

        $photoPath = null;
        
        if ($request->hasFile('photo')) {
            // Handle file upload
            $photoPath = $request->file('photo')->store('photos', 'public');
        } elseif ($request->filled('photo')) {
            // Handle URL string (from ImageBB or other external services)
            $photoPath = $request->photo;
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'address' => $request->address,
            'photo' => $photoPath,
            'password' => Hash::make($request->password),
            'role' => $request->role ?? 'user',
        ]);

        $token = $user->createToken('auth_token')->plainTextToken;

        // Log registration
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'user_registered',
            'model_type' => 'User',
            'model_id' => $user->id,
            'new_values' => $user->only(['name', 'email', 'role']),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'User registered successfully',
            'user' => $user,
            'token' => $token
        ], 201);
    }

    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors()
            ], 422);
        }

        if (!Auth::attempt($request->only('email', 'password'))) {
            // Log failed login attempt
            AuditLog::create([
                'user_id' => null,
                'action' => 'login_failed',
                'new_values' => ['email' => $request->email],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials'
            ], 401);
        }

        $user = User::where('email', $request->email)->firstOrFail();
        $token = $user->createToken('auth_token')->plainTextToken;

        // Log successful login
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'login',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Login successful',
            'user' => $user,
            'token' => $token
        ], 200);
    }

    public function logout(Request $request)
    {
        // Log logout
        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'logout',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully'
        ], 200);
    }

    public function me(Request $request)
    {
        return response()->json([
            'success' => true,
            'user' => $request->user()
        ], 200);
    }

    /**
     * Handle profile update with photo
     */
    public function updateProfile(Request $request)
    {
        $user = $request->user();
        
        // Dynamic photo validation
        $photoValidationRule = 'nullable';
        
        if ($request->hasFile('photo')) {
            $photoValidationRule = 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048';
        } elseif ($request->filled('photo')) {
            $photoValidationRule = 'nullable|string|url';
        }

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:255',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'photo' => $photoValidationRule,
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation errors',
                'errors' => $validator->errors()
            ], 422);
        }

        $updateData = $request->only(['name', 'phone', 'address']);

        // Handle photo update
        if ($request->hasFile('photo')) {
            // Handle file upload
            $updateData['photo'] = $request->file('photo')->store('photos', 'public');
        } elseif ($request->filled('photo')) {
            // Handle URL string
            $updateData['photo'] = $request->photo;
        }

        // Store old values for audit log
        $oldValues = $user->only(array_keys($updateData));

        $user->update($updateData);

        // Log profile update
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'profile_updated',
            'model_type' => 'User',
            'model_id' => $user->id,
            'old_values' => $oldValues,
            'new_values' => $updateData,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully',
            'user' => $user->fresh()
        ], 200);
    }
}