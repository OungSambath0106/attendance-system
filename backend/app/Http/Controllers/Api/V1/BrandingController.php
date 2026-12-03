<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Setting;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BrandingController
{
    private const SIZES = [180, 192, 512];

    public function upload(Request $request, AuditLogService $audit)
    {
        $input = $request->validate([
            'logo' => 'required|image|mimes:png,jpg,jpeg,webp|max:4096|dimensions:max_width=3000,max_height=3000',
        ]);
        $image = @imagecreatefromstring(file_get_contents($input['logo']->getRealPath()));
        if (!$image) {
            throw ValidationException::withMessages(['logo' => ['The image could not be decoded.']]);
        }

        $version = (string) Str::uuid();
        $directory = "company-logos/$version";
        $url = "/api/v1/branding/logo/$version/192";
        $disk = Storage::disk('local');

        try {
            foreach (self::SIZES as $size) {
                $icon = imagecreatetruecolor($size, $size);
                imagealphablending($icon, false);
                imagesavealpha($icon, true);
                imagefill($icon, 0, 0, imagecolorallocatealpha($icon, 0, 0, 0, 127));
                $scale = min($size / imagesx($image), $size / imagesy($image));
                $width = max(1, (int) round(imagesx($image) * $scale));
                $height = max(1, (int) round(imagesy($image) * $scale));
                imagecopyresampled($icon, $image, intdiv($size - $width, 2), intdiv($size - $height, 2), 0, 0,
                    $width, $height, imagesx($image), imagesy($image));
                ob_start();
                imagepng($icon);
                $png = ob_get_clean();
                abort_unless($png && $disk->put("$directory/$size.png", $png), 500);
            }

            $previous = DB::transaction(function () use ($request, $audit, $url) {
                $setting = Setting::firstOrCreate(['key' => 'company_logo'], ['type' => 'string']);
                $setting = Setting::lockForUpdate()->findOrFail($setting->id);
                $old = $setting->value;
                $before = $setting->attributesToArray();
                $setting->update(['value' => $url, 'updated_by' => $request->user()->id]);
                $audit->record($request, 'setting.updated', $setting, $before);
                return $old;
            });
        } catch (\Throwable $exception) {
            $disk->deleteDirectory($directory);
            throw $exception;
        }

        if ($oldVersion = $this->version($previous)) {
            $disk->deleteDirectory("company-logos/$oldVersion");
        }

        return ['success' => true, 'data' => ['company_logo' => $url]];
    }

    public function logo(string $version, int $size)
    {
        abort_unless(in_array($size, self::SIZES, true)
            && $version === $this->version(Setting::where('key', 'company_logo')->value('value')), 404);
        $disk = Storage::disk('local');
        $image = "company-logos/$version/$size.png";
        abort_unless($disk->exists($image), 404);
        return $disk->response($image, headers: [
            'Content-Type' => 'image/png',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    public function favicon()
    {
        $version = $this->version(Setting::where('key', 'company_logo')->value('value'));
        if (!$version) {
            return response('', 204, ['Cache-Control' => 'no-store']);
        }

        return new \Illuminate\Http\RedirectResponse(
            "/api/v1/branding/logo/$version/192",
            302,
            ['Cache-Control' => 'no-store'],
        );
    }

    public function manifest()
    {
        $settings = Setting::whereIn('key', ['company_name', 'company_logo'])->pluck('value', 'key');
        $version = $this->version($settings->get('company_logo'));

        return response()->json([
            'id' => '/', 'start_url' => '/', 'scope' => '/', 'display' => 'standalone',
            'name' => ($settings->get('company_name') ?: 'CARE').' Attendance', 'short_name' => 'CARE Attendance',
            'icons' => array_map(fn ($size) => [
                'src' => $version ? "/api/v1/branding/logo/$version/$size" : "/icon-$size.png",
                'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => 'any',
            ], [192, 512]),
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'no-cache']);
    }

    private function version(?string $url): ?string
    {
        $prefix = '/api/v1/branding/logo/';
        if (!$url || !str_starts_with($url, $prefix)) {
            return null;
        }
        [$version] = explode('/', substr($url, strlen($prefix)), 2);
        return Str::isUuid($version) ? $version : null;
    }
}
