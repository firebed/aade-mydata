<?php

declare(strict_types=1);

namespace Tests;

use Firebed\AadeMyData\Models\DigitalGoodsMovement\Response as DeliveryResponse;
use Firebed\AadeMyData\Models\Statements\StatementResponse;
use PHPUnit\Framework\TestCase;

class ResponseToStringTest extends TestCase
{
    public function test_delivery_response_casts_to_its_status_code()
    {
        $this->assertSame('Success', (string) new DeliveryResponse(['statusCode' => 'Success']));
    }

    public function test_delivery_response_without_status_code_casts_to_an_empty_string()
    {
        $this->assertSame('', (string) new DeliveryResponse);
    }

    public function test_statement_response_casts_to_its_status_code()
    {
        $this->assertSame('Success', (string) new StatementResponse(['statusCode' => 'Success']));
    }

    public function test_statement_response_without_status_code_casts_to_an_empty_string()
    {
        $this->assertSame('', (string) new StatementResponse);
    }
}
