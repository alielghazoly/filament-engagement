<?php

namespace Uniparticle\FilamentEngagement\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Uniparticle\FilamentEngagement\Contracts\BusinessReport;
use Uniparticle\FilamentEngagement\Models\ApiKey;
use Uniparticle\FilamentEngagement\Reports\BusinessQuery;

/** Serves the reports your application registers under "business". */
class BusinessController
{
    use Responds;

    public function index(Request $request): JsonResponse
    {
        if ($request->query() !== []) {
            return $this->invalid(array_map(fn () => ['Unknown parameter.'], $request->query()));
        }

        $reports = [];

        foreach (array_keys((array) config('engagement.business')) as $name) {
            $report = $this->report($name);
            $parameters = ['from', 'to', 'community', 'unit'];

            $reports[] = [
                'report'      => $name,
                'path'        => '/' . trim(config('engagement.reports.path'), '/') . "/business/{$name}",
                'description' => $report->description(),
                'access'      => $report->personal() ? ApiKey::USERS : ApiKey::REPORTS,
                'parameters'  => array_merge($parameters, array_keys($report->parameters())),
            ];
        }

        return $this->ok($reports);
    }

    public function show(Request $request, string $report): JsonResponse
    {
        $instance = $this->report($report);

        if ($instance === null) {
            return new JsonResponse(['status_code' => 404, 'message' => 'No such report.'], 404);
        }

        $key = $request->attributes->get(AuthenticateApiKey::ATTRIBUTE);

        if ($instance->personal() && ! $key->allows(ApiKey::USERS)) {
            return new JsonResponse(
                ['status_code' => 403, 'message' => 'This key does not have "' . ApiKey::USERS . '" access.'],
                403,
            );
        }

        $query = BusinessQuery::parse($request->query(), $instance->parameters());

        if (is_array($query)) {
            return $this->invalid($query);
        }

        $data = $instance->build($query);

        if ($instance->personal()) {
            Log::info('Analytics user data accessed', [
                'api_key_id' => $key->id,
                'api_key'    => $key->name,
                'report'     => "business/{$report}",
                'query'      => $query->describe(),
                'ip'         => $request->ip(),
            ]);
        }

        return $this->ok($data, ['query' => $query->describe()]);
    }

    private function report(string $name): ?BusinessReport
    {
        $class = ((array) config('engagement.business'))[$name] ?? null;

        return $class === null ? null : app($class);
    }
}
