<?php

declare(strict_types=1);

namespace App\Domain\Skill;

final class Simulator
{
    /**
     * @return array{principal:float, months:int, monthly_rate:float, final_value:float}
     */
    public function simulate(float $principal, int $months, float $monthlyRate): array
    {
        if ($principal < 0 || $months < 0 || $monthlyRate < 0) {
            throw new \InvalidArgumentException('Parametros invalidos para simulacao.');
        }

        $value = $principal;
        for ($i = 0; $i < $months; $i++) {
            $value *= (1 + $monthlyRate);
        }

        return [
            'principal' => $principal,
            'months' => $months,
            'monthly_rate' => $monthlyRate,
            'final_value' => round($value, 2),
        ];
    }
}
