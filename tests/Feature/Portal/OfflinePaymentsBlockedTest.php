<?php

namespace Tests\Feature\Portal;

use App\Models\Banking\Transaction;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Feature\PaymentTestCase;

/** A customer must not be able to record a payment without review. */
class OfflinePaymentsBlockedTest extends PaymentTestCase
{
    public $alias = 'offline-payments';

    public $setting_request = [
        'name' => 'offline payments',
        'code' => 'offline-payments.cash.99',
        'customer' => 1, // the least safe setting: shown to customers
        'order' => 1,
        'description' => 'description',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->updateSetting();
        $this->loginAsCustomer();
        $this->createInvoice();
    }

    protected function assertRefused(callable $request): void
    {
        $status = $this->invoice->fresh()->status;
        $refused = false;

        try {
            $request()->assertNotFound();
            $refused = true;
        } catch (NotFoundHttpException $e) {
            $refused = true;
        }

        $this->assertTrue($refused);
        $this->assertNotSame('paid', $status);
        $this->assertSame($status, $this->invoice->fresh()->status);
        $this->assertSame(0, Transaction::where('document_id', $this->invoice->id)->count());
    }

    public function testPortalCustomerCannotConfirmAPayment(): void
    {
        foreach (['offline-payments.cash.99', 'bank-transfer.card', ''] as $method) {
            $this->assertRefused(fn () => $this->loginAs($this->customer_user)->post(
                route('portal.offline-payments.invoices.confirm', $this->invoice->id),
                ['payment_method' => $method, 'type' => 'income', 'amount' => 1]
            ));
        }
    }

    public function testSignedLinkCannotConfirmAPayment(): void
    {
        auth()->logout();

        $this->assertRefused(fn () => $this->post(
            URL::signedRoute('signed.offline-payments.invoices.confirm', [$this->invoice->id]),
            ['payment_method' => 'offline-payments.cash.99', 'type' => 'income']
        ));
    }

    public function testTheConfirmFormIsNotServedEither(): void
    {
        $this->assertRefused(fn () => $this->loginAs($this->customer_user)->get(
            route('portal.offline-payments.invoices.show', [$this->invoice->id, 'payment_method' => 'offline-payments.cash.99'])
        ));
    }

    public function testTheCustomerStillSeesTheInvoice(): void
    {
        $this->loginAs($this->customer_user)->get(route('portal.invoices.show', $this->invoice->id))->assertOk();
        $this->get(URL::signedRoute('signed.invoices.show', [$this->invoice->id]))->assertOk();
    }
}
