<?php

namespace App\Http\Requests;

use App\Models\Client;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final readonly class ClientScheduleContext
{
    private function __construct(
        private string $date,
        private string $view,
        private ?string $layout,
    ) {}

    public static function from(Request $request): ?self
    {
        if (! $request->query->has('from_schedule')) {
            return null;
        }

        $context = Validator::make($request->query(), [
            'from_schedule' => ['required', 'accepted'],
            'date' => ['required', 'date_format:Y-m-d'],
            'view' => ['required', 'in:week,month'],
            'layout' => ['nullable', 'in:list,schedule'],
        ])->validate();

        return new self($context['date'], $context['view'], $context['layout'] ?? null);
    }

    /** @return array{date:string, view:string, layout:?string} */
    public function toArray(): array
    {
        return ['date' => $this->date, 'view' => $this->view, 'layout' => $this->layout];
    }

    public function redirect(Client $client, ?CarbonImmutable $slot = null): RedirectResponse
    {
        return to_route('clients.show', [
            'client' => $client,
            'tab' => 'publish',
            'date' => $slot?->toDateString() ?? $this->date,
            'view' => $this->view,
            'layout' => $this->layout,
        ]);
    }
}
