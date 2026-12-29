<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserDetailResource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Public self-registration for readers only.
     * Always enforces the 'reader' role regardless of request payload.
     */
    public function register(Request $request): JsonResponse
    {
        $request->merge([
            'name' => trim((string) $request->input('name', '')),
            'email' => strtolower(trim((string) $request->input('email', ''))),
            'dni' => trim((string) $request->input('dni', '')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'dni' => ['required', 'string', 'max:20', 'unique:users,dni'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ], [
            'name.required' => 'El nombre completo es obligatorio.',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email' => 'Ingresa un formato de correo electrónico válido.',
            'email.unique' => 'Ya existe una cuenta registrada con este correo electrónico.',
            'dni.required' => 'El DNI es obligatorio para solicitar préstamos.',
            'dni.unique' => 'Ya existe una cuenta registrada con este DNI.',
            'branch_id.required' => 'Debes seleccionar tu sucursal preferida.',
            'branch_id.exists' => 'La sucursal seleccionada no es válida.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.min' => 'La contraseña debe tener al menos 6 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        $readerRole = Role::where('name', 'reader')->firstOrFail();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'dni' => $validated['dni'],
            'branch_id' => $validated['branch_id'],
            'password' => Hash::make($validated['password']),
            'role_id' => $readerRole->id,
        ]);

        $user->load([
            'role:id,name,display_name,description',
            'branch:id,name,city,address',
        ]);
        $token = $user->createToken('auth-token')->plainTextToken;

        return response()->json([
            'status' => 'created',
            'message' => 'Cuenta de lector creada exitosamente.',
            'token' => $token,
            'user' => (new UserDetailResource($user))->resolve($request),
        ], 201);
    }

    /**
     * Authenticate user and issue Sanctum token.
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Las credenciales proporcionadas son incorrectas.'],
            ]);
        }

        $user->load([
            'role:id,name,display_name,description',
            'branch:id,name,city,address',
        ]);
        $token = $user->createToken('auth-token')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'token' => $token,
            'user' => (new UserDetailResource($user))->resolve($request),
        ]);
    }

    /**
     * Get authenticated user profile.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load([
            'role:id,name,display_name,description',
            'branch:id,name,city,address',
        ]);

        return response()->json([
            'status' => 'success',
            'user' => (new UserDetailResource($user))->resolve($request),
        ]);
    }

    /**
     * Logout and revoke token.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();

        return response()->json([
            'message' => 'Sesión cerrada correctamente',
        ]);
    }
}
