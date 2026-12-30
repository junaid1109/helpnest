<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sla\SaveBusinessHoursRequest;
use App\Models\Workspace;
use App\Support\BusinessHours;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * The hours SLA clocks run in. New due dates use them straight away; tickets already open keep
 * the dates they were given until their priority or status next changes.
 */
class BusinessHoursController extends Controller
{
    public function show(Workspace $workspace): JsonResponse
    {
        Gate::authorize('view', $workspace);

        return $this->present($workspace);
    }

    public function update(SaveBusinessHoursRequest $request, Workspace $workspace): JsonResponse
    {
        $days = collect(BusinessHours::DAYS)
            ->mapWithKeys(fn (string $day) => [$day => $request->validated("days.{$day}")])
            ->all();

        $workspace->forceFill(array_filter([
            'business_hours' => $days,
            'timezone' => $request->validated('timezone'),
        ], fn ($value) => $value !== null))->save();

        return $this->present($workspace);
    }

    public function destroy(Workspace $workspace): JsonResponse
    {
        Gate::authorize('update', $workspace);

        $workspace->forceFill(['business_hours' => null])->save();

        return $this->present($workspace);
    }

    private function present(Workspace $workspace): JsonResponse
    {
        return response()->json([
            'timezone' => $workspace->timezone,
            'always_open' => $workspace->business_hours === null,
            'days' => $workspace->business_hours,
            'suggested' => BusinessHours::WEEKDAYS_NINE_TO_FIVE,
        ]);
    }
}
