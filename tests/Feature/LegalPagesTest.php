<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_privacy_policy_page_is_publicly_accessible(): void
    {
        $this->get(route('legal.privacy'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('legal/privacy-policy'));
    }

    public function test_terms_of_service_page_is_publicly_accessible(): void
    {
        $this->get(route('legal.terms'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('legal/terms-of-service'));
    }

    public function test_data_deletion_page_is_publicly_accessible(): void
    {
        $this->get(route('legal.data-deletion'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('legal/data-deletion'));
    }
}
