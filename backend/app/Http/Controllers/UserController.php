<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\RoleSummaryResource;
use App\Http\Resources\UserDetailResource;
use App\Http\Resources\UserSummaryResource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    /**
     * GET /api/v1/users - List all staff users and readers with constrained role & branch summaries.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $users = User::select(['id', 'name', 'email', 'dni', 'role_id', 'branch_id', 'suspended_until'])
            ->with([
                'role:id,name,display_name',
                'branch:id,name',
            ])
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => UserSummaryResource::collection($users)->resolve($request),
        ]);
    }

    /**
     * GET /api/v1/roles - List available system roles with presentation metadata.
     */
    public function roles(Request $request): JsonResponse
    {
        $roles = Role::select(['id', 'name', 'display_name', 'description'])->get();

        return response()->json([
            'status' => 'success',
            'data' => RoleSummaryResource::collection($roles)->resolve($request),
        ]);
    }

    /**
     * POST /api/v1/users - Register new user / staff member.
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', User::class);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:6',
            'role_id' => 'required|exists:roles,id',
            'branch_id' => 'nullable|exists:branches,id',
            'dni' => 'nullable|string|max:20|unique:users,dni',
        ]);

        $role = Role::find($validated['role_id']);

        // Mandatory branch restriction for desk librarian
        if ($role && $role->name === 'librarian' && empty($validated['branch_id'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'La asignación de sede física (branch_id) es obligatoria para el rol de Bibliotecario de Sede.',
            ], 422);
        }

        $dni = isset($validated['dni']) && trim((string) $validated['dni']) !== ''
            ? trim((string) $validated['dni'])
            : null;

        $user = User::create([
            'name' => $validated['name'],
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'role_id' => $validated['role_id'],
            'branch_id' => $validated['branch_id'] ?? null,
            'dni' => $dni,
        ]);

        $user->load([
            'role:id,name,display_name,description',
            'branch:id,name,city,address',
        ]);

        return response()->json([
            'status' => 'created',
            'message' => 'Usuario registrado exitosamente',
            'data' => (new UserDetailResource($user))->resolve($request),
        ], 201);
    }

    /**
     * PUT /api/v1/users/{id} - Update user data and role assignment.
     */
    public function update(Request $request, string|int $id): JsonResponse
    {
        $user = User::find($id);

        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Usuario no encontrado',
            ], 404);
        }

        Gate::authorize('update', $user);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|string|email|max:255|unique:users,email,'.$id,
            'password' => 'sometimes|nullable|string|min:6',
            'role_id' => 'sometimes|required|exists:roles,id',
            'branch_id' => 'sometimes|nullable|exists:branches,id',
            'dni' => 'sometimes|nullable|string|max:20|unique:users,dni,'.$id,
        ]);

        // Self-privilege degradation guard
        if ($request->user() && (int) $request->user()->id === (int) $user->id) {
            if (isset($validated['role_id']) && (int) $validated['role_id'] !== (int) $user->role_id) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Operación no permitida: no puedes revocar o modificar tus propios privilegios de administración.',
                ], 403);
            }
        }

        if (isset($validated['role_id'])) {
            $role = Role::find($validated['role_id']);
            $targetBranchId = $validated['branch_id'] ?? $user->branch_id;
            if ($role && $role->name === 'librarian' && empty($targetBranchId)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'La asignación de sede física es obligatoria para el rol de Bibliotecario de Sede.',
                ], 422);
            }
        }

        if (! empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        if (array_key_exists('dni', $validated)) {
            $validated['dni'] = $validated['dni'] !== null && trim((string) $validated['dni']) !== ''
                ? trim((string) $validated['dni'])
                : null;
        }

        $user->update($validated);
        $user->load([
            'role:id,name,display_name,description',
            'branch:id,name,city,address',
        ]);

        return response()->json([
            'status' => 'updated',
            'message' => 'Usuario actualizado correctamente',
            'data' => (new UserDetailResource($user))->resolve($request),
        ]);
    }

    /**
     * DELETE /api/v1/users/{id} - Revoke tokens and delete user.
     */
    public function destroy(Request $request, string|int $id): JsonResponse
    {
        $user = User::find($id);

        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Usuario no encontrado',
            ], 404);
        }

        // Self-deletion lockout prevention
        if ($request->user() && (int) $request->user()->id === (int) $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Operación no permitida: no puedes eliminar o suspender tu propia cuenta activa.',
            ], 403);
        }

        Gate::authorize('delete', $user);

        // Revoke Sanctum tokens
        $userName = $user->name;
        $user->tokens()->delete();
        $user->delete();

        return response()->json([
            'status' => 'deleted',
            'message' => "Cuenta de \"{$userName}\" eliminada correctamente.",
        ]);
    }
}
