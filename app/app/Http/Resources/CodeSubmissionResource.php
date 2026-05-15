<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CodeSubmissionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // The analysisResult relation must be eager-loaded (with('analysisResult'))
        // for the 'analysis' field to contain real data instead of null.
        $ar = $this->analysisResult;

        return [
            'id'           => $this->id,
            'project_id'   => $this->project_id,
            'file_id'      => $this->file_id,
            'language'     => $this->language,
            'status'       => $this->status,
            'code_content' => $this->code_content,
            'created_at'   => $this->created_at->toDateTimeString(),
            'submitted_at' => $this->created_at->format('Y-m-d H:i'),

            // Full analysis data so the chat UI can display the AI response
            'analysisResult' => $ar ? [
                'efficiency_score' => $ar->efficiency_score,
                'issues_found'     => $ar->issues_found,
                'suggestions'      => $ar->suggestions,
                'optimized_code'   => $ar->optimized_code,
                'raw_output'       => $ar->raw_output,
            ] : null,

            // Summary kept for backward compatibility
            'analysis' => $ar ? [
                'efficiency_score'  => $ar->efficiency_score,
                'issues_count'      => count($ar->issues_found ?? []),
                'suggestions_count' => count($ar->suggestions ?? []),
            ] : null,
        ];
    }
}