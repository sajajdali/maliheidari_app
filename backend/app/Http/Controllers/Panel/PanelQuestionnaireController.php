<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\Question;
use App\Domain\Clients\Models\QuestionnaireAnswer;
use App\Domain\Clients\Models\QuestionnaireResponse;
use App\Domain\Staff\Models\Staff;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PanelQuestionnaireController extends Controller
{
    public function questions(Request $request): JsonResponse
    {
        $set = $request->query('set', 'intake');
        $questions = Question::where('set', $set)
            ->where('is_active', true)
            ->orderBy('position')
            ->get();

        return response()->json(['questions' => $questions]);
    }

    public function saveResponse(Request $request, Client $client): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($client, 'clients.edit') || $staff->canAccessPermission('clients.create'), 403);

        $data = $request->validate([
            'set' => ['required', 'in:intake,before_next'],
            'complete' => ['sometimes', 'boolean'],
            'answers' => ['required', 'array'],
            'answers.*.question_id' => ['required', 'integer', 'exists:questions,id'],
            'answers.*.value' => ['nullable'],
        ]);

        $response = QuestionnaireResponse::firstOrCreate(
            ['client_id' => $client->id, 'set' => $data['set']],
            ['filled_by_staff_id' => $staff->id]
        );

        foreach ($data['answers'] as $ans) {
            QuestionnaireAnswer::updateOrCreate(
                ['response_id' => $response->id, 'question_id' => $ans['question_id']],
                ['value' => ['v' => $ans['value'] ?? null]]
            );
        }

        if (! empty($data['complete'])) {
            $response->update(['completed_at' => now()]);
            if ($data['set'] === 'intake') {
                $client->update(['intake_completed' => true]);
            }
        }

        return response()->json(['response' => $response->load('answers')]);
    }
}
