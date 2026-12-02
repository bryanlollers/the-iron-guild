<?php

namespace App\Http\Requests;

use App\Actions\Notifications\NotificationSection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarkNotificationsReadRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => ['required_without:through_id', 'prohibits:through_id,through_at,sections', 'integer', 'min:1'],
            'through_id' => ['required_without:id', 'integer', 'min:0'],
            'through_at' => ['required_with:through_id', 'date_format:Y-m-d H:i:s'],
            'sections' => ['sometimes', 'required', 'array', 'max:'.count(NotificationSection::cases())],
            'sections.*' => ['required', Rule::enum(NotificationSection::class)],
        ];
    }

    /** @return list<NotificationSection>|null */
    public function sections(): ?array
    {
        $sections = $this->validated('sections');

        return $sections === null ? null : array_map(NotificationSection::from(...), $sections);
    }
}
