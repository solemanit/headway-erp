<?php

namespace App\Services\Students;

use App\Exceptions\BusinessRuleException;
use App\Http\Resources\V1\Students\StudentMatchResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * A student with the same name and phone is already registered. Rendered as
 * 422 with code "possible_duplicate" and the existing records under "matches";
 * the client may resubmit with confirm_duplicate=true to register anyway.
 */
class PossibleDuplicateStudentException extends BusinessRuleException
{
    public const string CODE = 'possible_duplicate';

    /**
     * @param  Collection<int, StudentMatch>  $matches
     */
    public function __construct(private readonly Collection $matches)
    {
        parent::__construct(
            'A student with the same name and phone number is already registered. '
            .'Open the existing record, or confirm that this is a different person to register anyway.',
            422,
            ['phone' => ['A student with this name and phone number already exists.']],
            self::CODE,
        );
    }

    /** @return Collection<int, StudentMatch> */
    public function matches(): Collection
    {
        return $this->matches;
    }

    public function render(Request $request): JsonResponse
    {
        $response = parent::render($request);

        /** @var array<string, mixed> $payload */
        $payload = $response->getData(true);
        $payload['matches'] = $this->matches
            ->map(fn (StudentMatch $match): array => (new StudentMatchResource($match))->resolve($request))
            ->all();

        return $response->setData($payload);
    }
}
