<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\EmailTemplate;
use Illuminate\Http\Request;

/**
 * API shape of an email template (Part 5, F-Endpoints-to-impleme-014).
 * Content is included on single-resource responses only (withContent).
 */
final class TemplateResource extends ApiResource
{
    public function __construct(mixed $resource, private readonly bool $withContent = false)
    {
        parent::__construct($resource);
    }

    protected function resourceAttributes(Request $request): array
    {
        /** @var EmailTemplate $template */
        $template = $this->resource;

        $attributes = [
            'uid' => $template->uid,
            'name' => $template->name,
            'builder' => $template->builder?->value,
            'category_uid' => $template->category?->uid,
            'is_gallery' => (bool) $template->is_gallery,
            'created_at' => $template->created_at?->toIso8601String(),
            'updated_at' => $template->updated_at?->toIso8601String(),
        ];

        if ($this->withContent) {
            $attributes['content_html'] = $template->content_html;
        }

        return $attributes;
    }
}
