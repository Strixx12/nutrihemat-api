<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

trait AuthorizesProfileAccess
{
    /**
     * Resolve profile for an authenticated request with Pertemuan 4 cross-account 403 isolation.
     */
    protected function resolveAuthorizedProfile(Request $request, mixed $profileId = null): Profile
    {
        /** @var User $user */
        $user = $request->user();

        if ($profileId === null || $profileId === '') {
            return $user->primaryProfile();
        }

        if (filter_var($profileId, FILTER_VALIDATE_INT) === false || (int) $profileId <= 0) {
            throw ValidationException::withMessages([
                'profile_id' => ['ID profil harus berupa angka bulat positif.'],
            ]);
        }

        $profile = Profile::find((int) $profileId);

        if (! $profile) {
            throw ValidationException::withMessages([
                'profile_id' => ['Profil tidak ditemukan.'],
            ]);
        }

        Gate::authorize('view', $profile);

        return $profile;
    }
}
