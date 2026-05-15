<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AnalysisResultResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                => $this->id,
            'efficiency_score'  => $this->efficiency_score,
            'issues_found'      => $this->issues_found,      
            'suggestions'       => $this->suggestions,       
            'optimized_code'    => $this->optimized_code,
            'raw_output'        => $this->raw_output,
            'created_at'        => $this->created_at->format('Y-m-d H:i'),
        ];
    }
}