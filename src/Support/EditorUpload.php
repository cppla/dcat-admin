<?php

namespace Dcat\Admin\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;

/** Server-issued storage targets for the authenticated editor image endpoints. */
class EditorUpload
{
    public static function context(string $editor, ?string $disk, string $directory): string
    {
        $disk = $disk ?: config('admin.upload.disk');
        $directory = trim($directory, '/');
        if (! is_string($disk) || $disk === '' || preg_match('~(^|/)\.{1,2}(/|$)|[\\\\\x00-\x1f\x7f]~', $directory)) {
            throw new \InvalidArgumentException('Invalid editor upload storage target.');
        }

        return Crypt::encryptString(json_encode([
            'version' => 1,
            'editor' => $editor,
            'disk' => $disk,
            'directory' => $directory,
            'session' => hash('sha256', csrf_token()),
            'expires' => now()->addHours(8)->getTimestamp(),
        ], JSON_THROW_ON_ERROR));
    }

    public static function store(Request $request, string $editor, string $field): string
    {
        $context = static::resolve($request, $editor);
        $request->validate([
            $field => [
                'required', 'file', 'image',
                'mimes:jpg,jpeg,png,gif,webp,bmp',
                'extensions:jpg,jpeg,png,gif,webp,bmp',
                'max:'.max(1, (int) config('admin.upload.editor_max_size', 5120)),
            ],
        ]);

        $file = $request->file($field);
        // The extension comes from the inspected content, never the supplied name.
        $name = Str::random(40).'.'.$file->extension();
        $disk = Storage::disk($context['disk']);
        $path = $disk->putFileAs($context['directory'], $file, $name);
        if ($path === false) {
            throw new \RuntimeException('Unable to store the editor image.');
        }

        return $disk->url($path);
    }

    protected static function resolve(Request $request, string $editor): array
    {
        $token = $request->input('_upload_context');
        if (! is_string($token) || ! $request->hasSession() || ! is_string($request->session()->token())) {
            static::invalidContext();
        }
        try {
            $context = json_decode(Crypt::decryptString($token), true, 16, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException $exception) {
            static::invalidContext();
        }

        if (! is_array($context)
            || ($context['version'] ?? null) !== 1
            || ($context['editor'] ?? null) !== $editor
            || ! is_string($context['disk'] ?? null)
            || ! is_string($context['directory'] ?? null)
            || ! is_string($context['session'] ?? null)
            || ! is_int($context['expires'] ?? null)
            || $context['expires'] <= now()->getTimestamp()
            || ! hash_equals($context['session'], hash('sha256', $request->session()->token()))
            || ($request->filled('disk') && $request->input('disk') !== $context['disk'])
            || ($request->has('dir') && (! is_string($request->input('dir')) || trim($request->input('dir'), '/') !== $context['directory']))) {
            static::invalidContext();
        }

        return $context;
    }

    protected static function invalidContext(): never
    {
        throw ValidationException::withMessages([
            '_upload_context' => 'The editor upload context is invalid or expired. Reload the editor and try again.',
        ]);
    }
}
