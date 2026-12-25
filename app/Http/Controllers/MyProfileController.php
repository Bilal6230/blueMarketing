<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

final class MyProfileController extends Controller
{
    public function edit(Request $request)
    {
        return view('admin.my-profile', ['user' => $request->user(), 'title' => 'My Profile']);
    }

    /**
     * Serve the signed-in user's avatar through Laravel instead of relying on
     * public/storage being a symlink (often different on shared hosting).
     * Never accept a client-provided path or arbitrary user identifier.
     */
    public function avatar(Request $request)
    {
        $path = $request->user()->avatar;
        if (!is_string($path)
            || !preg_match('~^avatar/[A-Za-z0-9._-]+$~D', $path)
            || !Storage::disk('public')->exists($path)) {
            return redirect(asset('images/default-avatar.svg'));
        }

        $mime = Storage::disk('public')->mimeType($path);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            return redirect(asset('images/default-avatar.svg'));
        }

        return Storage::disk('public')->response($path, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], 'inline');
    }

    public function update(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'not_regex:/[<>\x00-\x1F\x7F]/u'],
            'gender' => ['required', 'in:male,female,other'],
            'phone_number' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-() ]+$/'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120','dimensions:max_width=4096,max_height=4096'],
            'current_password' => ['nullable', 'required_with:password', 'string', 'current_password'],
            'password' => ['nullable', 'string', 'confirmed', Password::min(8)],
            'password_confirmation' => ['nullable', 'string'],
        ]);

        $newAvatar = null;
        $previousAvatar = $user->avatar;
        if ($request->hasFile('avatar')) {
            try {
                $newAvatar = $request->file('avatar')->store('avatar', 'public');
                if (!is_string($newAvatar) || $newAvatar === ''
                    || !Storage::disk('public')->exists($newAvatar)) {
                    throw new \RuntimeException('Profile image upload did not persist on the configured public storage disk.');
                }
            } catch (\Throwable $exception) {
                report($exception);
                return response()->json([
                    'message' => 'Profile image could not be saved on the server. Check storage/app/public permissions and available disk space.',
                    'errors' => ['avatar' => ['Image upload failed on server storage.']],
                ], 500);
            }
        }

        try {
            $user->name = trim($validated['name']);
            $user->gender = $validated['gender'];
            $user->phone_number = trim($validated['phone_number']);
            if ($newAvatar !== null) {
                $user->avatar = $newAvatar;
            }
            if (!empty($validated['password'])) {
                $user->password = Hash::make($validated['password']);
            }
            $user->save();
        } catch (\Throwable $exception) {
            if ($newAvatar !== null) Storage::disk('public')->delete($newAvatar);
            throw $exception;
        }

        // Only clean up our own managed upload files, never arbitrary disk paths.
        if ($newAvatar !== null && $previousAvatar
            && preg_match('~^avatar/[A-Za-z0-9._-]+$~D', $previousAvatar)
            && $previousAvatar !== $newAvatar
            && !\App\Models\User::withTrashed()->where('avatar',$previousAvatar)->exists()) {
            Storage::disk('public')->delete($previousAvatar);
        }

        return response()->json([
            'success' => true,
            'message' => 'Your profile has been updated successfully.',
            'profile' => [
                'name' => $user->name,
                'gender' => $user->gender,
                'phone_number' => $user->phone_number,
                'avatar_url' => $user->avatar ? route('my-profile.avatar') : null,
            ],
        ]);
    }
}
