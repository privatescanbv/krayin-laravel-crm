<?php

namespace App\Support\Insurance;

/**
 * The actor of an insurance related action, always taken from the current context: callers cannot
 * name another actor.
 */
final class InsuranceActor
{
    /**
     * @return array{id: ?int, label: string, channel: string}
     */
    public static function current(): array
    {
        $userId = auth()->guard('user')->id();

        if ($userId !== null) {
            return [
                'id'      => (int) $userId,
                'label'   => 'user:'.$userId,
                'channel' => request()->is('api/*') ? 'api' : 'web',
            ];
        }

        if (app()->runningInConsole()) {
            return ['id' => null, 'label' => 'console:'.($_SERVER['argv'][1] ?? 'artisan'), 'channel' => 'console'];
        }

        return ['id' => null, 'label' => 'system', 'channel' => 'system'];
    }
}
