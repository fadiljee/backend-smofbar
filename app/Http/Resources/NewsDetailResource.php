<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class NewsDetailResource extends NewsResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'summary' => $this->summary,
        ];
    }
}
