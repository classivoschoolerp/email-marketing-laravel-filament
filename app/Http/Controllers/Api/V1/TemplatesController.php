<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\TemplateBuilder;
use App\Http\Requests\Api\V1\StoreTemplateRequest;
use App\Http\Requests\Api\V1\UpdateTemplateRequest;
use App\Http\Resources\Api\V1\TemplateResource;
use App\Models\EmailTemplate;
use App\Services\Templates\TemplateContentSaver;
use App\Services\Templates\TemplateQuota;
use App\Support\Api\ApiEnvelope;
use App\Support\Api\ApiQuery;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/templates (F-Endpoints-to-impleme-014). Customer-owned templates
 * only (gallery/system rows are panel concerns); content writes go through
 * TemplateContentSaver so revisions + the unsubscribe-tag check behave exactly
 * like the panel editor.
 */
final class TemplatesController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = EmailTemplate::query(); // Tenant scope — customer rows only.
        ApiQuery::applyFilters($query, $request, ['name', 'builder']);
        ApiQuery::applySort($query, $request, ['name', 'created_at', 'updated_at'], '-created_at');

        $paginator = ApiQuery::paginate($query, $request);

        return ApiEnvelope::paginated(
            $paginator,
            TemplateResource::collection($paginator->items())->resolve($request),
        );
    }

    public function store(StoreTemplateRequest $request, TemplateQuota $quota, TemplateContentSaver $saver): JsonResponse
    {
        $customer = app(CurrentCustomer::class)->get();

        if ($customer !== null) {
            $this->guarded(fn () => $quota->assertCanCreate($customer));
        }

        $data = $request->validated();

        $template = new EmailTemplate;
        $template->customer_id = $customer?->id;
        $template->name = $data['name'];
        $template->builder = TemplateBuilder::tryFrom((string) ($data['builder'] ?? '')) ?? TemplateBuilder::Html;
        $template->save();

        if (($data['content_html'] ?? null) !== null) {
            $this->guarded(fn () => $saver->save($template, ['content_html' => (string) $data['content_html']]));
        }

        return ApiEnvelope::data(
            (new TemplateResource($template->refresh(), withContent: true))->resolve($request),
            status: 201,
        );
    }

    public function show(Request $request, string $uid): JsonResponse
    {
        $template = $this->findTemplate($uid);

        return ApiEnvelope::data((new TemplateResource($template, withContent: true))->resolve($request));
    }

    public function update(UpdateTemplateRequest $request, TemplateContentSaver $saver, string $uid): JsonResponse
    {
        $template = $this->findTemplate($uid);
        $data = $request->validated();

        if (array_key_exists('name', $data)) {
            $template->name = $data['name'];
        }

        if (array_key_exists('builder', $data)) {
            $template->builder = TemplateBuilder::from((string) $data['builder']);
        }

        $template->save();

        if (array_key_exists('content_html', $data) && $data['content_html'] !== null) {
            $this->guarded(fn () => $saver->save($template, ['content_html' => (string) $data['content_html']]));
        }

        return ApiEnvelope::data((new TemplateResource($template->refresh(), withContent: true))->resolve($request));
    }

    public function destroy(string $uid): JsonResponse
    {
        $template = $this->findTemplate($uid);
        $template->delete();

        return ApiEnvelope::data(['deleted' => true]);
    }

    private function findTemplate(string $uid): EmailTemplate
    {
        /** @var EmailTemplate|null $template */
        $template = EmailTemplate::query()->where('uid', $uid)->first();

        return $template ?? $this->notFound();
    }
}
