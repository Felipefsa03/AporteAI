<?php

declare(strict_types=1);

namespace App\Domain\Skill;

final class SkillRouter
{
    /** @return 'aporte'|'question'|'education'|'simulator' */
    public function route(string $message): string
    {
        $normalized = mb_strtolower(trim($message));

        if ($normalized === '') {
            return 'aporte';
        }

        if (str_contains($normalized, 'simular') || str_contains($normalized, 'simulador')) {
            return 'simulator';
        }

        if (str_contains($normalized, 'o que e') || str_contains($normalized, 'o que é')
            || str_contains($normalized, 'explique') || str_contains($normalized, 'conceito')) {
            return 'education';
        }

        if (str_contains($normalized, '?') || str_contains($normalized, 'como')
            || str_contains($normalized, 'risco') || str_contains($normalized, 'liquidez')) {
            return 'question';
        }

        return 'aporte';
    }
}
