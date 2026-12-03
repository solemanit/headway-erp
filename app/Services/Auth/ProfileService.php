<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Self-service profile changes of the signed-in user.
 */
class ProfileService
{
    /**
     * Current password was already verified by validation when the email changes.
     *
     * @param  array{name: string, email: string, phone: string|null}  $data
     */
    public function update(User $user, array $data): User
    {
        $user->fill($data)->save();

        return $user;
    }

    /**
     * Stores the new picture on the public disk, then removes the previous one.
     */
    public function updateAvatar(User $user, UploadedFile $file): User
    {
        $disk = Storage::disk(User::AVATAR_DISK);
        $path = $disk->putFile(User::AVATAR_DIRECTORY, $file);

        if ($path === false) {
            throw new RuntimeException('The profile picture could not be stored.');
        }

        $previous = $user->avatar_path;

        try {
            DB::transaction(fn () => $user->forceFill(['avatar_path' => $path])->save());
        } catch (Throwable $e) {
            $disk->delete($path);

            throw $e;
        }

        if ($previous !== null && $previous !== $path) {
            $disk->delete($previous);
        }

        return $user;
    }
}
