<?php

namespace Uniparticle\FilamentEngagement\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Uniparticle\FilamentEngagement\Models\AppEvent;
use Uniparticle\FilamentEngagement\Models\Campaign;
use Uniparticle\FilamentEngagement\Models\Segment;
use Uniparticle\FilamentEngagement\Push\CampaignException;
use Uniparticle\FilamentEngagement\Push\Campaigns;
use Uniparticle\FilamentEngagement\Push\PushReport;
use Uniparticle\FilamentEngagement\Segments\Segments;

class CampaignController
{
    use Paginates;
    use ReadsBody;
    use Responds;

    private const SEGMENT = ['required', 'integer', 'min:1', 'max:9223372036854775807'];

    public function __construct(private Campaigns $campaigns, private Segments $segments) {}

    public function index(Request $request): JsonResponse
    {
        [$values, $errors] = $this->parameters($request);

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        $query = Campaign::query()->orderByDesc('id');
        $total = (clone $query)->count();

        return $this->ok(
            $query->forPage((int) $values['page'], (int) $values['per_page'])->get()->map($this->present(...))->all(),
            ['pagination' => $this->pagination($values, $total)],
        );
    }

    /** One campaign with its results. */
    public function show(PushReport $report, string $code): JsonResponse
    {
        $campaign = Campaign::query()->where('code', $code)->first();

        if ($campaign === null) {
            return new JsonResponse(['status_code' => 404, 'message' => 'No such campaign.'], 404);
        }

        $ids = [$campaign->notification_id];

        // anything else the apps reported with this campaign ID
        $events = DB::connection(config('engagement.connection'))->table((new AppEvent())->getTable())
            ->where('campaign_id', $campaign->code)
            ->select('name')
            ->selectRaw('count(*) as times, count(distinct visitor_key) as people')
            ->groupBy('name')->orderBy('name')->get()
            ->map(fn (object $row) => ['name' => $row->name, 'times' => (int) $row->times, 'users' => (int) $row->people])
            ->all();

        return $this->ok($this->present($campaign) + [
            'segment_definition' => $campaign->segment_definition,
            'results'            => $report->each($ids)[0],
            'by_platform'        => $report->byPlatform($ids),
            'failures'           => $report->failures($ids),
            'events_with_campaign_id' => $events,
        ]);
    }

    /** Who a send would reach. The segment is refreshed first. */
    public function preview(Request $request): JsonResponse
    {
        if ($problem = $this->problem()) {
            return $problem;
        }

        [$body, $errors] = $this->body($request, ['segment_id' => self::SEGMENT]);

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        $segment = Segment::query()->find((int) $body['segment_id']);

        if ($segment === null) {
            return $this->invalid(['segment_id' => ['No such segment.']]);
        }

        return $this->ok(['segment_id' => $segment->id] + $this->campaigns->preview($segment));
    }

    public function store(Request $request): JsonResponse
    {
        if ($problem = $this->problem()) {
            return $problem;
        }

        [$body, $errors] = $this->body($request, [
            'code'       => ['required', 'string', 'regex:' . Campaigns::CODE],
            'name'       => ['required', 'string', 'max:100'],
            'segment_id' => self::SEGMENT,
            'message'    => ['required', 'array'],
        ]);

        $message = is_array($body['message'] ?? null) ? $body['message'] : [];

        if (! isset($errors['message'])) {
            $rules = $this->campaigns->channel()->validation();

            foreach (array_diff(array_keys($message), array_keys($rules)) as $unknown) {
                $errors["message.{$unknown}"][] = 'Unknown field.';
            }

            foreach (Validator::make($message, $rules)->errors()->toArray() as $field => $messages) {
                $errors["message.{$field}"] = $messages;
            }
        }

        $segment = isset($errors['segment_id']) ? null : Segment::query()->find((int) $body['segment_id']);

        if (! isset($errors['segment_id']) && $segment === null) {
            $errors['segment_id'][] = 'No such segment.';
        }

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        $key = $request->attributes->get(AuthenticateApiKey::ATTRIBUTE);

        try {
            $campaign = $this->campaigns->send($segment, $body['code'], $body['name'], $message, mb_substr("api: {$key->name}", 0, 150));
        } catch (CampaignException $e) {
            return new JsonResponse(
                ['status_code' => $e->status, 'message' => $e->getMessage(), 'errors' => [$e->field => [$e->getMessage()]]],
                $e->status,
            );
        }

        return $this->ok($this->present($campaign))->setStatusCode(201);
    }

    /** @return array<string, mixed> */
    private function present(Campaign $campaign): array
    {
        return [
            'campaign_id'     => $campaign->code,
            'name'            => $campaign->name,
            'segment_id'      => $campaign->segment_id,
            'segment_name'    => $campaign->segment_name,
            'notification_id' => $campaign->notification_id,
            'message'         => $campaign->message,
            'selected'        => $campaign->selected,
            'excluded'        => (object) ($campaign->excluded ?? []),
            'eligible'        => $campaign->eligible,
            'created_by'      => $campaign->created_by,
            'created_at'      => $campaign->created_at?->toIso8601String(),
        ];
    }

    private function problem(): ?JsonResponse
    {
        $problem = $this->campaigns->channel() === null
            ? 'Push campaigns are not configured.'
            : $this->segments->setupProblem();

        return $problem === null ? null : new JsonResponse(['status_code' => 503, 'message' => $problem], 503);
    }
}
