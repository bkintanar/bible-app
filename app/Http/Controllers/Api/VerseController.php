<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\VerseContentRequest;
use App\Http\Traits\ApiResponseTrait;
use App\Services\BibleService;
use Illuminate\Http\JsonResponse;

class VerseController extends Controller
{
    use ApiResponseTrait;

    private const MAX_VERSES = 100;

    public function __invoke(VerseContentRequest $request, BibleService $bible): JsonResponse
    {
        $refs = $request->query('refs');
        if (! is_string($refs) || trim($refs) === '' || strlen($refs) > 2048) {
            return $this->errorResponse('Provide refs as a comma-separated list of OSIS references, such as John.3.16 or John.3.16-18.', 422);
        }

        $requested = [];
        $total = 0;
        foreach (explode(',', $refs) as $ref) {
            if (! preg_match('/\A((?:[1-3] *)?[A-Za-z][A-Za-z ]{1,24})\.([1-9][0-9]{0,2})\.([1-9][0-9]{0,2})(?:-([1-9][0-9]{0,2}))?\z/', trim($ref), $parts)) {
                return $this->errorResponse('Invalid verse reference. Use an OSIS reference such as John.3.16 or John.3.16-18.', 422);
            }

            $chapter = (int) $parts[2];
            $start = (int) $parts[3];
            $end = (int) ($parts[4] ?? $start);
            if ($end < $start) {
                return $this->errorResponse('A verse range must end at or after its starting verse.', 422);
            }

            $total += $end - $start + 1;
            if ($total > self::MAX_VERSES) {
                return $this->errorResponse('Request at most '.self::MAX_VERSES.' verses at a time.', 422);
            }

            $book = $bible->resolveBookName($parts[1]);
            if ($book === null) {
                return $this->notFoundResponse("Book {$parts[1]} not found.");
            }

            for ($verse = $start; $verse <= $end; $verse++) {
                $osis = "{$book}.{$chapter}.{$verse}";
                $requested[$osis] = [
                    'osis_id' => $osis,
                    'book_osis_id' => $book,
                    'chapter_number' => $chapter,
                    'verse_number' => $verse,
                ];
            }
        }

        $contents = $bible->getCurrentReader()->getVerseContents(array_keys($requested), $request->includesMarkup());
        foreach ($requested as $osis => $verse) {
            if (! $contents->has($osis)) {
                return $this->notFoundResponse("Verse {$osis} not found.");
            }
            $requested[$osis] = $verse + $contents[$osis]->toArray();
        }

        return $this->successResponse([
            'translation' => strtoupper($bible->getCurrentTranslationKey()),
            'total_verses' => count($requested),
            'verses' => array_values($requested),
        ]);
    }
}
