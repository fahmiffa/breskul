<?php

namespace App\Services;

use Illuminate\Support\Facades\Auth;

class AppContext
{
    protected array $settings = [];

    public function load(): void
    {
        $user = Auth::user();

        if (!$user) {
            return;
        }

        if ($user->role == 1) {
            $app = $user->app()
                ->with('features')
                ->first();
        } else {
            $app = $user->employeeData?->app()
                ->with('features')
                ->first();
        }


        if (!$app) {
            return;
        }

        $features = $app->features->pluck('name')->toArray();

        $this->settings = [
            'id'          => $app->id,
            'name'        => $app->name,
            'payment_ponpes' => in_array('payment_ponpes',$features),
            'school_mode' => in_array('junior', $features),
            'halaqoh'     => in_array('halaqoh', $features),
            'junior'     => in_array('junior', $features),
            'senior'     => in_array('senior', $features),
            'rfid'        => in_array('rfid', $features),
            'jurnal'      => in_array('jurnal', $features),
            'student'      => in_array('student', $features),
            'features'    => $features,
        ];

    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? $default;
    }

    public function hasFeature(string $feature): bool
    {
        return in_array(
            $feature,
            $this->settings['features'] ?? [],
            true
        );
    }

    public function all(): array
    {
        return $this->settings;
    }
}