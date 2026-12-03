<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Admin\UpdateSettingsRequest;
use App\Http\Requests\Api\V1\Admin\UploadLogoRequest;
use App\Services\Settings\SettingsService;
use Illuminate\Http\JsonResponse;

class SettingController extends ApiController
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * GET /settings/public (no authentication) — branding and localization the
     * SPA needs before login: institute name, tagline, logo URL, currency, date format.
     */
    public function showPublic(): JsonResponse
    {
        return $this->success($this->settings->public());
    }

    /** GET /settings — every setting grouped, with type metadata (settings.view). */
    public function index(): JsonResponse
    {
        $this->authorize('settings.view');

        return $this->success($this->settings->grouped());
    }

    /** PUT /settings — partial update of any defined setting (settings.manage). */
    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        $this->authorize('settings.manage');

        $this->settings->update($request->settings());

        return $this->success($this->settings->grouped(), 'Settings updated successfully.');
    }

    /** POST /settings/logo — replace the institute logo (settings.manage). */
    public function uploadLogo(UploadLogoRequest $request): JsonResponse
    {
        $this->authorize('settings.manage');

        $url = $this->settings->storeLogo($request->file('logo'));

        return $this->success(['logo_url' => $url], 'Logo uploaded successfully.');
    }
}
