<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\VerseContentRequest;
use App\Http\Traits\ApiResponseTrait;
use App\Services\BibleService;
use Illuminate\Http\JsonResponse;

class ChapterController extends Controller
{
    use ApiResponseTrait;

    private const MAX_CHAPTERS = 5;

    private BibleService $bibleService;

    public function __construct(BibleService $bibleService)
    {
        $this->bibleService = $bibleService;
    }

    public function show(VerseContentRequest $request, string $bookOsisId, int $chapterNumber): JsonResponse
    {
        $chapter = $this->chapterContent($bookOsisId, $chapterNumber, $request->includesMarkup());

        return $chapter === null
            ? $this->notFoundResponse('Chapter not found')
            : $this->successResponse(['translation' => $this->translation()] + $chapter);
    }

    public function index(VerseContentRequest $request): JsonResponse
    {
        $refs = $request->query('refs');
        if (! is_string($refs) || trim($refs) === '' || strlen($refs) > 128) {
            return $this->errorResponse('Provide refs as a comma-separated list of OSIS chapter references, such as John.3,John.4.', 422);
        }

        $references = explode(',', $refs);
        if (count($references) > self::MAX_CHAPTERS) {
            return $this->errorResponse('Request at most '.self::MAX_CHAPTERS.' chapters at a time.', 422);
        }

        $chapters = [];
        foreach ($references as $reference) {
            if (! preg_match('/\A([1-3]?[A-Za-z]{2,12})\.([1-9][0-9]{0,2})\z/', trim($reference), $parts)) {
                return $this->errorResponse('Invalid chapter reference. Use an OSIS chapter reference such as John.3.', 422);
            }

            $key = strtolower($parts[1]).'.'.$parts[2];
            if (isset($chapters[$key])) {
                continue;
            }

            $chapter = $this->chapterContent($parts[1], (int) $parts[2], $request->includesMarkup());
            if ($chapter === null) {
                return $this->notFoundResponse("Chapter {$parts[1]}.{$parts[2]} not found.");
            }
            $chapters[$key] = $chapter;
        }

        return $this->successResponse([
            'translation' => $this->translation(),
            'total_chapters' => count($chapters),
            'chapters' => array_values($chapters),
        ]);
    }

    private function translation(): string
    {
        return strtoupper($this->bibleService->getCurrentTranslationKey());
    }

    private function chapterContent(string $bookOsisId, int $chapterNumber, bool $includeMarkup): ?array
    {
        $canonical = $this->bibleService->canonicalBookId($bookOsisId);
        if ($canonical === null) {
            return null;
        }

        $reference = "{$canonical}.{$chapterNumber}";
        $verses = $this->bibleService->getCurrentReader()->getChapterVerseContents($reference, $includeMarkup);
        if ($verses->isEmpty()) {
            return null;
        }

        return [
            'book_osis_id' => $canonical,
            'chapter_number' => $chapterNumber,
            'chapter_reference' => $reference,
            'total_verses' => $verses->count(),
            'verses' => $verses->toArray(),
        ];
    }

    /**
     * Get verses for a specific chapter
     * GET /api/books/{bookOsisId}/chapters/{chapterNumber}/verses
     */
    public function verses(string $bookOsisId, int $chapterNumber): JsonResponse
    {
        try {
            if (! $this->bibleService->chapterExists($bookOsisId, $chapterNumber)) {
                return $this->notFoundResponse('Chapter not found');
            }

            $chapterOsisRef = "{$bookOsisId}.{$chapterNumber}";
            $verses = $this->bibleService->getVerses($chapterOsisRef);

            $data = [
                'book_osis_id' => $bookOsisId,
                'chapter_number' => $chapterNumber,
                'chapter_reference' => $chapterOsisRef,
                'verses' => $verses->toArray(),
                'total_verses' => $verses->count(),
            ];

            return $this->successResponse($data, 'Verses retrieved successfully');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('API failure', ['route' => request()->path(), 'exception' => $e]);

            return $this->errorResponse('Failed to retrieve verses', 500);
        }
    }

    /**
     * Get a specific verse
     * GET /api/books/{bookOsisId}/chapters/{chapterNumber}/verses/{verseNumber}
     */
    public function verse(string $bookOsisId, int $chapterNumber, int $verseNumber): JsonResponse
    {
        try {
            $verseOsisId = "{$bookOsisId}.{$chapterNumber}.{$verseNumber}";

            if ($this->bibleService->hasEnhancedFeatures()) {
                $verseDetails = $this->bibleService->getVerseWithDetails($verseOsisId);
            } else {
                $verse = $this->bibleService->getVerseByReference($bookOsisId, $chapterNumber, $verseNumber);
                $verseDetails = $verse ? ['verse' => $verse] : null;
            }

            if (! $verseDetails) {
                return $this->notFoundResponse('Verse not found');
            }

            return $this->successResponse($verseDetails, 'Verse retrieved successfully');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('API failure', ['route' => request()->path(), 'exception' => $e]);

            return $this->errorResponse('Failed to retrieve verse', 500);
        }
    }
}
