<?php

namespace Tests\Feature;

use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceApiTest extends TestCase {
    use RefreshDatabase;

    private string $adminToken = 'test-admin-token';

    protected function setUp(): void {
        parent::setUp();
        config()->set('services.admin.api_key', $this->adminToken);
    }

    private function validPayload(array $overrides = []): array {
        return array_merge([
            'document_type'   => 'invoice',
            'customer_name'   => 'Sarah Jenkins',
            'customer_email'  => 'sarah@example.co.uk',
            'billing_address' => '42 High Street, London SW1A 1AA',
            'service_type'    => 'End of Tenancy Deep Clean',
            'work_status'     => 'work_to_be_done',
            'issue_date'      => '2026-12-03',
            'due_date'        => '2026-12-10',
            'items'           => [
                [
                    'description' => 'Deep Clean (3-Bed House)',
                    'quantity'    => 1,
                    'unit_price'  => 350,
                    'tax_rate'    => 20,
                ],
            ],
        ], $overrides);
    }

    public function test_store_invoice_and_quote_use_new_airwallex_bank_details_by_default(): void {
        foreach (['invoice', 'quote'] as $docType) {
            $response = $this->postJson('/api/admin/invoices', $this->validPayload([
                'document_type' => $docType,
            ]), [
                'Authorization' => "Bearer {$this->adminToken}",
            ]);

            $response->assertStatus(201)
                ->assertJsonPath('invoice.bank_details_json.bank_name', 'Airwallex (UK) Limited')
                ->assertJsonPath('invoice.bank_details_json.account_name', 'Premium Expert Services Limited')
                ->assertJsonPath('invoice.bank_details_json.sort_code', '041907')
                ->assertJsonPath('invoice.bank_details_json.account_number', '04425645');
        }
    }

    public function test_email_and_pdf_views_render_new_airwallex_bank_details_when_missing(): void {
        $unpaidInvoice = new Invoice([
            'document_type'   => 'invoice',
            'document_number' => 'INV-2026-0099',
            'customer_name'   => 'Jane Doe',
            'customer_email'  => 'jane@example.com',
            'billing_address' => '10 Downing Street, London',
            'service_type'    => 'Deep Cleaning',
            'work_status'     => 'work_to_be_done',
            'issue_date'      => '2026-12-03',
            'status'          => 'sent',
            'subtotal'        => 200,
            'tax_rate'        => 20,
            'tax_amount'      => 40,
            'total_amount'    => 240,
            'amount_paid'     => 0,
            'balance_due'     => 240,
        ]);

        $emailHtml = view('emails.customer_document', ['invoice' => $unpaidInvoice])->render();
        $pdfHtml = view('pdf.document_pdf', ['invoice' => $unpaidInvoice])->render();

        foreach ([$emailHtml, $pdfHtml] as $html) {
            $this->assertStringContainsString('Airwallex (UK) Limited', $html);
            $this->assertStringContainsString('Premium Expert Services Limited', $html);
            $this->assertStringContainsString('041907', $html);
            $this->assertStringContainsString('04425645', $html);
            $this->assertStringNotContainsString('HSBC UK', $html);
            $this->assertStringNotContainsString('Joseph Awe', $html);
        }

        $paidReceipt = new Invoice([
            'document_type'   => 'receipt',
            'document_number' => 'REC-2026-0099',
            'customer_name'   => 'Jane Doe',
            'customer_email'  => 'jane@example.com',
            'billing_address' => '10 Downing Street, London',
            'service_type'    => 'Deep Cleaning',
            'work_status'     => 'work_done',
            'issue_date'      => '2026-12-03',
            'payment_date'    => '2026-12-03',
            'status'          => 'paid',
            'subtotal'        => 200,
            'tax_rate'        => 20,
            'tax_amount'      => 40,
            'total_amount'    => 240,
            'amount_paid'     => 240,
            'balance_due'     => 0,
        ]);

        $receiptEmailHtml = view('emails.customer_document', ['invoice' => $paidReceipt])->render();
        $receiptPdfHtml = view('pdf.document_pdf', ['invoice' => $paidReceipt])->render();

        foreach ([$receiptEmailHtml, $receiptPdfHtml] as $html) {
            $this->assertStringContainsString('Airwallex (UK) Limited', $html);
            $this->assertStringContainsString('Premium Expert Services Limited', $html);
            $this->assertStringContainsString('041907', $html);
            $this->assertStringContainsString('04425645', $html);
            $this->assertStringNotContainsString('HSBC UK', $html);
            $this->assertStringNotContainsString('Joseph Awe', $html);
        }
    }
}
