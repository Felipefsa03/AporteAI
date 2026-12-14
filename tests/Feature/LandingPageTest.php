<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class LandingPageTest extends TestCase
{
    public function testLandingPageRendersPositioningAndWhatsAppCta(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Seu assistente de investimentos');
        $response->assertSee('Mais tempo para viver. Mais inteligência para investir.');
        $response->assertSee('https://w.app/qfyenx', false);
    }
}
