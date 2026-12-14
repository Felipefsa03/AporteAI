<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Skill\KnowledgeBase;
use App\Domain\Skill\OutputGuard;
use App\Domain\Skill\Simulator;
use App\Domain\Skill\SkillRouter;
use PHPUnit\Framework\TestCase;

final class SkillTest extends TestCase
{
    public function testRouterClassifiesSimulator(): void
    {
        $router = new SkillRouter();
        self::assertSame('simulator', $router->route('simular aporte de 1000'));
    }

    public function testRouterClassifiesEducation(): void
    {
        $router = new SkillRouter();
        self::assertSame('education', $router->route('O que é liquidez?'));
    }

    public function testRouterClassifiesQuestion(): void
    {
        $router = new SkillRouter();
        self::assertSame('question', $router->route('Qual o risco desse ativo?'));
    }

    public function testKnowledgeBaseSearchesApprovedContent(): void
    {
        $kb = new KnowledgeBase([
            ['title' => 'Liquidez', 'content' => 'Liquidez é a facilidade de converter em dinheiro.', 'version' => '1.0'],
        ]);
        $results = $kb->search('liquidez');
        self::assertCount(1, $results);
        self::assertSame('Liquidez', $results[0]['title']);
    }

    public function testSimulatorComputesFinalValue(): void
    {
        $sim = new Simulator();
        $result = $sim->simulate(1000, 2, 0.01);
        self::assertSame(1020.1, $result['final_value']);
    }

    public function testOutputGuardRejectsForbiddenTerms(): void
    {
        $guard = new OutputGuard();
        self::assertFalse($guard->isAllowed('Rentabilidade garantida de 10%'));
        self::assertTrue($guard->isAllowed('Análise informativa, sem promessa de rentabilidade.'));
    }
}
