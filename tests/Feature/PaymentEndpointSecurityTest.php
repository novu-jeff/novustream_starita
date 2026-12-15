<?php

namespace Tests\Feature;

use App\Services\NovuPayCheckoutService;
use Tests\TestCase;

class PaymentEndpointSecurityTest extends TestCase
{
    public function test_public_payment_sample_page_is_gone(): void
    {
        $this->get('/payment/test-status')->assertNotFound();
    }

    public function test_webhook_rejects_a_client_id_that_does_not_match(): void
    {
        $service = $this->app->make(NovuPayCheckoutService::class);
        $signature = $service->signatureFor('ORDER-CLIENT', 'paid');

        $this->postJson('/webhooks/novupay', [
            'req_id' => 'ORDER-CLIENT',
            'status' => 'paid',
            'signature' => $signature,
            'client_id' => 'not-the-bacolor-client',
        ])->assertStatus(401)
            ->assertJson([
                'status' => 'error',
                'message' => 'Invalid client',
            ]);
    }

    public function test_legacy_callback_cannot_mark_a_bill_paid_without_a_token(): void
    {
        $this->postJson('/api/transaction/callback', [
            'reference_no' => 'BILL-SHOULD-NOT-PAY',
            'payment_id' => 'PAY-1',
            'payment_amount' => 100,
        ])->assertStatus(401);
    }

    public function test_starita_host_is_not_a_redirect_target_when_bacolor_hosts_are_unset(): void
    {
        config([
            'app.bacolor_portal_host' => '',
            'app.bacolor_admin_host' => '',
        ]);

        $response = $this->get('http://portal.staritawaterdistrictpamp.gov.ph/login');
        $location = (string) $response->headers->get('Location');

        $this->assertStringNotContainsString('staritawaterdistrict', $location);
    }
}
