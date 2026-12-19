<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponseTrait;
use App\Services\BibleService;
use Illuminate\Http\JsonResponse;

class BibleController extends Controller
{
    use ApiResponseTrait;

    private BibleService $bibleService;

    public function __construct(BibleService $bibleService)
    {
        $this->bibleService = $bibleService;
    }

    /**
     * Get Bible capabilities and metadata
     * GET /api/capabilities
     */
    public function capabilities(): JsonResponse
    {
        try {
            $capabilities = $this->bibleService->getCapabilities();
            $capabilities['translation'] = strtoupper($this->bibleService->getCurrentTranslationKey());
            $capabilities['endpoints'] = [
                'books' => '/api/books',
                'book' => '/api/books/{bookOsisId}',
                'book_chapters' => '/api/books/{bookOsisId}/chapters',
                'chapter' => '/api/books/{bookOsisId}/chapters/{chapterNumber}',
                'chapter_batch' => '/api/chapters?refs={refs}',
                'chapter_formatted_verses' => '/api/books/{bookOsisId}/chapters/{chapterNumber}/verses',
                'verse' => '/api/books/{bookOsisId}/chapters/{chapterNumber}/verses/{verseNumber}',
                'verse_batch' => '/api/verses?refs={refs}',
                'search' => '/api/search?q={query}',
            ];

            return $this->successResponse($capabilities, 'Capabilities retrieved successfully');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('API failure', ['route' => request()->path(), 'exception' => $e]);

            return $this->errorResponse('Failed to retrieve capabilities', 500);
        }
    }
}
