<?php

namespace App\Http\Resources\Api\V1\Client;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\MemberNotification
 */
class MemberNotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            // deposit, withdrawal ou repayment_due
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'credit_id' => $this->data['credit_id'] ?? null,
            'transaction_id' => $this->data['transaction_id'] ?? null,
            'read' => $this->read_at !== null,
            'date' => $this->created_at?->toIso8601String(),
        ];
    }
}
