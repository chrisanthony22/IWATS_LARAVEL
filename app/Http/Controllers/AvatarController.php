<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AvatarController extends Controller
{
    private const SIZE = 256;

    /** Streams a user's photo to logged-in users. The URL carries ?v=timestamp so a new photo is never served from cache. */
    public function show(User $user)
    {
        $disk = Storage::disk('avatars');
        abort_unless($user->avatar_path && $disk->exists($user->avatar_path), 404);

        return response()->file($disk->path($user->avatar_path), [
            'Content-Type'           => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, max-age=86400',
        ]);
    }

    /** Only the account owner can change their own photo (it always uses the logged-in user). */
    public function store(Request $request)
    {
        $request->validate([
            'avatar' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048',
                         'dimensions:min_width=100,min_height=100,max_width=6000,max_height=6000'],
        ], [
            'avatar.max'        => 'The photo must be 2 MB or smaller.',
            'avatar.mimes'      => 'Use a JPG, PNG or WEBP image.',
            'avatar.dimensions' => 'The photo must be at least 100x100 and no larger than 6000x6000 pixels.',
        ]);

        $img = @imagecreatefromstring(file_get_contents($request->file('avatar')->getRealPath()));
        abort_unless($img, 422, 'That image could not be read.');

        // centered square crop, then resize
        $w = imagesx($img);
        $h = imagesy($img);
        $s = min($w, $h);
        $out = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));   // white behind transparent PNGs
        imagecopyresampled($out, $img, 0, 0, intdiv($w - $s, 2), intdiv($h - $s, 2), self::SIZE, self::SIZE, $s, $s);

        ob_start();
        imagejpeg($out, null, 85);
        $jpeg = ob_get_clean();

        $user = $request->user();
        $disk = Storage::disk('avatars');
        $name = $user->id . '-' . Str::random(12) . '.jpg';

        $disk->put($name, $jpeg);
        if ($user->avatar_path) {
            $disk->delete($user->avatar_path);
        }

        $user->forceFill(['avatar_path' => $name, 'avatar_updated_at' => now('Asia/Manila')->format('Ymd H:i:s')])->save();

        return back()->with('status', 'avatar-updated');
    }

    public function destroy(Request $request)
    {
        $user = $request->user();

        if ($user->avatar_path) {
            Storage::disk('avatars')->delete($user->avatar_path);
            $user->forceFill(['avatar_path' => null, 'avatar_updated_at' => null])->save();
        }

        return back()->with('status', 'avatar-removed');
    }
}