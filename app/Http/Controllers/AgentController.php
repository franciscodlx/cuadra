<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\UseCases\AssistOrganizer;
use App\Application\UseCases\DedicateCard;
use App\Application\UseCases\DraftDedication;
use App\Domain\Pool;
use App\Http\Requests\AssistRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Muse para quien organiza (ADR 0008). Nada de esto crea bolsas ni cobra. */
final class AgentController
{
    public function assist(AssistRequest $request, AssistOrganizer $assist): JsonResponse
    {
        $result = $assist->execute((string) $request->input('text', ''), $request->photo(), $request->history());

        return response()->json($result->toArray());
    }

    public function draftDedication(string $poolId, DraftDedication $draft): JsonResponse
    {
        return response()->json($draft->execute($poolId));
    }

    public function dedicate(Request $request, string $poolId, DedicateCard $dedicate): JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:'.Pool::MAX_DEDICATION]]);

        return response()->json(['dedication' => $dedicate->execute($poolId, (string) $data['text'])]);
    }
}
