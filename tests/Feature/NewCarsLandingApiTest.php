<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NewCarsLandingApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_cars_landing_returns_expected_shape(): void
    {
        $response = $this->getJson('/api/v1/editorial/new-cars-landing');

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => [
                'articles',
                'comparison_pairs',
                'listing_reviews',
                'faqs',
                'financing_partners',
                'insurance_partners',
            ],
        ]);

        $data = $response->json('data');
        $this->assertIsArray($data['faqs']);
        $this->assertGreaterThanOrEqual(4, count($data['faqs']));
        $this->assertArrayHasKey('question', $data['faqs'][0]);
        $this->assertArrayHasKey('answer', $data['faqs'][0]);
    }
}
