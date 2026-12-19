<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\LanguageSummaryResource;
use App\Models\Language;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LanguageController extends Controller
{
    /**
     * GET /api/v1/languages - List active languages using LanguageSummaryResource.
     */
    public function index(Request $request): JsonResponse
    {
        $languages = Language::select(['id', 'code', 'name', 'native_name', 'script'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => LanguageSummaryResource::collection($languages)->resolve($request),
        ]);
    }
}
