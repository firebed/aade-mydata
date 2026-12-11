<?php

declare(strict_types=1);

namespace Tests;

use Firebed\AadeMyData\Actions\GenerateUid;
use Firebed\AadeMyData\Enums\DigitalGoodsMovement\DeliveryEventType;
use Firebed\AadeMyData\Enums\DigitalGoodsMovement\DeliveryStatus;
use Firebed\AadeMyData\Enums\DigitalGoodsMovement\TransportType;
use Firebed\AadeMyData\Enums\IncomeClassificationCategory;
use Firebed\AadeMyData\Enums\IncomeClassificationType;
use Firebed\AadeMyData\Enums\RecType;
use Firebed\AadeMyData\Enums\TransmissionFailure;
use Firebed\AadeMyData\Exceptions\InvalidAttributeException;
use Firebed\AadeMyData\Models\Invoice;
use PHPUnit\Framework\TestCase;
use Tests\Traits\HandlesInvoiceXml;

class InvoiceTest extends TestCase
{
    use HandlesInvoiceXml;

    public function test_extra_fields_stay_on_the_invoice_but_are_never_sent_to_mydata(): void
    {
        $invoice = Invoice::factory()->make()->setExtraFields(['order' => 'SO-1'])->addExtraField('channel', 'web');

        $this->assertSame(['order' => 'SO-1', 'channel' => 'web'], $invoice->getExtraFields());
        $this->assertSame(['order' => 'SO-1', 'channel' => 'web'], $invoice->toArray()['extraFields']);
        $this->assertSame(['order' => 'SO-1'], Invoice::make(['extraFields' => ['order' => 'SO-1']])->getExtraFields());
        $this->assertArrayNotHasKey('extraFields', $invoice->sortedAttributes());
        $this->assertNull($this->toXML($invoice)->InvoicesDoc->invoice->extraFields);
    }

    public function test_invoice_xml()
    {
        $invoice = Invoice::factory()->make([
            'invoiceDetails' => [
                [
                    'lineNumber' => 1,
                    'netValue' => 5,
                    'recType' => RecType::FEES_LINE_WITH_VAT,
                    'incomeClassification' => [
                        [
                            'classificationType' => IncomeClassificationType::E3_561_001,
                            'classificationCategory' => IncomeClassificationCategory::CATEGORY_1_1,
                            'amount' => 5,
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertNotEmpty($invoice->toXml());
    }

    public function test_invoice_xml_with_category_1_95()
    {
        $invoice = new Invoice([
            'invoiceDetails' => [
                [
                    'lineNumber' => 1,
                    'netValue' => 5,
                    'recType' => RecType::FEES_LINE_WITH_VAT,
                    'incomeClassification' => [
                        [
                            'classificationType' => '',
                            'classificationCategory' => IncomeClassificationCategory::CATEGORY_1_95,
                            'amount' => 5,
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertNotEmpty($invoice->toXml());
        $this->assertNull($invoice->getInvoiceDetails()[0]->getIncomeClassification()[0]->getClassificationType());
    }

    public function test_it_populates_invoice_auto_filled_attributes()
    {
        $doc = $this->getRequestedDocFromXml();

        $this->assertCount(2, $doc->getInvoices());

        $invoice = $doc->getInvoices()[1];

        $this->assertEquals('5AD65A46SFD5498SDV416WS5F1VS65VDFS65VDF', $invoice->getUid());
        $this->assertEquals('800000165789544', $invoice->getMark());
        $this->assertEquals('800000165989544', $invoice->getCancelledByMark());
        $this->assertEquals('54AS56DS65VF4S65DF', $invoice->getAuthenticationCode());
        $this->assertEquals(3, $invoice->getTransmissionFailure());
        $this->assertEquals('https://www.akjjasd.com/asdkasdkasdkas?asasd=asdasd', $invoice->getQrCodeUrl());
    }

    public function test_it_hydrates_invoice_with_lifecycle_data()
    {
        $doc = $this->getRequestedDocFromXml('request-doc-with-delivery-lifecycle');

        $this->assertCount(1, $doc->getInvoices());

        $invoice = $doc->getInvoices()->first();

        $this->assertEquals('999A854DBC6FCFAEB2DBC32CBF82322540456F56', $invoice->getUid());
        $this->assertEquals(111111111111111, $invoice->getMark());
        $this->assertEquals('DEC42AAEFD57277D9F6E0B128C55A9C30FD0EE98', $invoice->getAuthenticationCode());
        $this->assertEquals(DeliveryStatus::IN_TRANSIT, $invoice->getInvoiceDeliveryStatus());

        $this->assertCount(1, $invoice->getDeliveryLifecycle());
        $lifecycle = $invoice->getDeliveryLifecycle()->first();

        $this->assertNotNull($lifecycle);
        $this->assertEquals(DeliveryEventType::REGISTER_TRANSFER, $lifecycle->getEventType());
        $this->assertEquals('2026-02-07T20:51:06Z', $lifecycle->getEventTimestamp());
        $this->assertEquals('777777777', $lifecycle->getActorVat());
        $this->assertEquals('222222222222222', $lifecycle->getMark());

        $details = $lifecycle->getTransportDetails();
        $this->assertNotNull($details);
        $this->assertEquals('AHN0011', $details->getVehicleNumber());
        $this->assertEquals(TransportType::PRIVATE_USE_TRUCK, $details->getTransportType());
        $this->assertEquals('2026-02-07T20:51:06Z', $details->getTimestamp());
        $this->assertEquals(777777777, $details->getCarrierVatNumber());
        $this->assertEquals('P22345', $details->getTrailorNumber());

        $location = $details->getLocation();
        $this->assertNotNull($location);
        $this->assertEquals(-81.901693, $location->getLatitude());
        $this->assertEquals(41.303921, $location->getLongitude());
    }

    public function test_invoice_validation()
    {
        $invoice = Invoice::factory()->make();
        $this->assertEmpty($invoice->validate(), 'Validation failed: '.print_r($invoice->validate(), true));
    }

    public function test_invoice_special_characters()
    {
        $invoice = Invoice::factory()->make();
        $invoice->getInvoiceDetails()[0]->setItemDescr('<Πλακάκια> & Είδη Υγιεινής');

        $xml = $invoice->toXml();
        $this->assertStringContainsString('<itemDescr>&lt;Πλακάκια&gt; &amp; Είδη Υγιεινής</itemDescr>', $xml);
    }

    public function test_an_unknown_enum_value_throws(): void
    {
        $invoice = Invoice::factory()->make();

        $this->expectException(InvalidAttributeException::class);
        $this->expectExceptionMessage("'wrong' is not a valid Firebed\AadeMyData\Enums\InvoiceType for attribute 'invoiceType'.");

        $invoice->getInvoiceHeader()->setInvoiceType('wrong');
    }

    public function test_invoice_validation_fail(): void
    {
        $invoice = Invoice::factory()->make();
        $invoice->getInvoiceSummary()->setTotalGrossValue(-10);

        $this->assertEquals([
            'field' => '{http://www.aade.gr/myDATA/invoice/v1.0}totalGrossValue',
            'message' => "The value '-10' is less than the minimum value allowed ('0').",
        ], $invoice->validate()[0]);
    }

    public function test_transmission_failure_is_sorted()
    {
        $invoice = Invoice::factory()->make();
        $invoice->setTransmissionFailure(TransmissionFailure::ERP_CONNECTION_FAILURE);
        $this->assertStringContainsString('<transmissionFailure>1</transmissionFailure>', $invoice->toXml());
    }

    public function test_auto_filled_fields()
    {
        $invoice = Invoice::factory()->make();
        $invoice->set('uid', 'test-uid');
        $invoice->set('mark', 'test-mark');
        $invoice->set('authenticationCode', 'test-auth-code');

        $this->assertStringContainsString('<uid>test-uid</uid>', $invoice->toXml());
        $this->assertStringContainsString('<mark>test-mark</mark>', $invoice->toXml());
        $this->assertStringContainsString('<authenticationCode>test-auth-code</authenticationCode>', $invoice->toXml());
    }

    public function test_guess_uid_is_computed_from_the_issuer_and_the_header()
    {
        $invoice = Invoice::factory()->make();
        $header = $invoice->getInvoiceHeader();

        $expected = (new GenerateUid)->handle(
            $invoice->getIssuer()->getVatNumber(),
            $header->getIssueDate(),
            $invoice->getIssuer()->getBranch(),
            $header->getInvoiceType(),
            $header->getSeries(),
            $header->getAa(),
            $header->getInvoiceVariationType(),
        );

        $this->assertSame($expected, $invoice->guessUid());
    }

    public function test_guess_uid_is_null_without_issuer_or_header()
    {
        $this->assertNull((new Invoice)->guessUid());

        $withoutIssuer = Invoice::factory()->make();
        $withoutIssuer->unset('issuer');
        $this->assertNull($withoutIssuer->guessUid());

        $withoutHeader = Invoice::factory()->make();
        $withoutHeader->unset('invoiceHeader');
        $this->assertNull($withoutHeader->guessUid());
    }

    public function test_guess_uid_is_null_without_a_series()
    {
        $invoice = Invoice::factory()->make();
        $invoice->getInvoiceHeader()->unset('series');

        $this->assertNull($invoice->guessUid());
    }
}
