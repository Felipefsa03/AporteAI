<?php

declare(strict_types=1);

namespace App\Domain\Skill;

final class OutputGuard
{
    private const FORBIDDEN = [
        'garantido',
        'rentabilidade garantida',
        'compre agora',
        'venda agora',
        'recomendo comprar',
        'recomendo vender',
    ];

    public function isAllowed(string $output): bool
    {
        $normalized = mb_strtolower($output);

        foreach (self::FORBIDDEN as $term) {
            if (str_contains($normalized, $term)) {
                return false;
            }
        }

        return true;
    }
}
