<?php

namespace Haidev6199\PaySwitch\Tests\Integration;

use Haidev6199\PaySwitch\Client\PaySwitchClient;
use Haidev6199\PaySwitch\Config\PaySwitchConfig;
use Haidev6199\PaySwitch\Endpoints;
use Haidev6199\PaySwitch\Exceptions\BusinessException;
use Haidev6199\PaySwitch\Tests\Support\MockTransport;
use PHPUnit\Framework\TestCase;

/**
 * Kiểm tra từng endpoint trong Postman collection "Checkout VCB" bằng mock HTTP.
 */
final class EndpointsTest extends TestCase
{
    private const BASE = 'http://payswitch.test';

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: string, 3: string[]}>
     */
    public function endpointProvider(): array
    {
        return [
            'add-merchant' => [
                'addMerchant',
                ['username' => 'merchant01', 'password' => 'Passw0rd!', 'merchantName' => 'Cua Hang ABC', 'shortName' => 'ABC', 'city' => 'Ho Chi Minh', 'ward' => 'Phuong Ben Nghe', 'address' => '123 Nguyen Hue', 'email' => 'merchant01@example.com', 'phone' => '0912345678'],
                '/api/merchant/add-merchant',
                ['username', 'password', 'merchantName', 'shortName', 'email', 'phone', 'city', 'ward', 'address'],
            ],
            'get-merchant' => [
                'getMerchant',
                ['merchantId' => 42],
                '/api/merchant/get-merchant',
                ['merchantId'],
            ],
            'update-merchant' => [
                'updateMerchant',
                ['merchantId' => 42, 'merchantName' => 'Cua Hang ABC - Updated', 'email' => 'merchant01@example.com', 'phone' => '0912345678', 'city' => 'Ho Chi Minh', 'ward' => 'Phuong Sai Gon', 'address' => '456 Le Loi'],
                '/api/merchant/update-merchant',
                ['merchantId', 'merchantName', 'email', 'phone', 'city', 'ward', 'address'],
            ],
            'add-acquirer' => [
                'addAcquirer',
                ['name' => 'ACQ00000001', 'description' => 'Ngan hang thanh toan', 'status' => 'ACTIVE'],
                '/api/merchant/add-acquirer',
                ['name', 'description', 'status'],
            ],
            'get-acquirer' => [
                'getAcquirer',
                ['name' => 'ACQ00000001'],
                '/api/merchant/get-acquirer',
                ['name'],
            ],
            'add-reader' => [
                'addReader',
                ['serialNumber' => 'SN0000000001', 'status' => 'ACTIVE', 'readerType' => 'PAX_A920', 'merchantId' => 42],
                '/api/reader/add-reader',
                ['serialNumber', 'status', 'readerType', 'merchantId'],
            ],
            'get-reader' => [
                'getReader',
                ['serialNumber' => 'SN0000000001'],
                '/api/reader/get-reader',
                ['serialNumber'],
            ],
            'reset-config-flags' => [
                'resetConfigFlags',
                ['allReaders' => true, 'configType' => 'CAPK'],
                '/api/reader/reset-config-flags',
                ['allReaders', 'configType'],
            ],
            'add-sys-tid' => [
                'addSysTid',
                ['sysTid' => 'ST000001', 'sysMid' => 'SM0000000000001', 'pin' => '123456', 'merchantId' => 42, 'address' => '123 Nguyen Hue', 'acquirerTid' => 'T0000001', 'acquirerMid' => 'M00000000000001', 'acquirer' => 'ACQ00000001', 'currency' => 'VND'],
                '/api/mid-tid/add-sys-tid',
                ['sysTid', 'sysMid', 'pin', 'merchantId', 'address', 'acquirerTid', 'acquirerMid', 'acquirer', 'currency'],
            ],
            'add-acquirer-tid' => [
                'addAcquirerTid',
                ['sysTid' => 'ST000001', 'tid' => 'U00000002', 'mid' => 'M00000001', 'acquirer' => 'ACQ00000001', 'status' => 'ACTIVE', 'currency' => 'VND'],
                '/api/mid-tid/add-acquirer-tid',
                ['sysTid', 'tid', 'mid', 'acquirer', 'status', 'currency'],
            ],
            'get-acquirer-tid' => [
                'getAcquirerTid',
                ['tid' => 'U00000002', 'acquirer' => 'ACQ00000001'],
                '/api/mid-tid/get-acquirer-tid',
                ['tid', 'acquirer'],
            ],
            'get-sys-tid' => [
                'getSysTid',
                ['sysTid' => 'ST000001'],
                '/api/mid-tid/get-sys-tid',
                ['sysTid'],
            ],
            'change-sys-tid-pin' => [
                'changeSysTidPin',
                ['sysTid' => 'ST000001', 'newPin' => '654321'],
                '/api/mid-tid/change-sys-tid-pin',
                ['sysTid', 'newPin'],
            ],
            'update-sys-tid-status' => [
                'updateSysTidStatus',
                ['sysTid' => 'ST000001', 'status' => 'SUSPENDED'],
                '/api/mid-tid/update-sys-tid-status',
                ['sysTid', 'status'],
            ],
        ];
    }

    public function testProviderCoversEveryEndpoint(): void
    {
        $covered = array_map(function (array $row): string {
            return $row[0];
        }, array_values($this->endpointProvider()));

        self::assertEqualsCanonicalizing(Endpoints::names(), $covered);
    }

    /**
     * @dataProvider endpointProvider
     *
     * @param array<string, mixed> $params
     * @param string[]             $expectedKeys
     */
    public function testEndpointSendsExpectedRequestAndParsesSuccess(string $method, array $params, string $path, array $expectedKeys): void
    {
        $transport = (new MockTransport())->respondJson(200, [
            'code' => '200',
            'message' => 'Success',
            'data' => ['id' => 1],
        ]);
        $client = new PaySwitchClient(new PaySwitchConfig(self::BASE), $transport);

        $response = $client->{$method}($params);

        self::assertTrue($response->success);
        self::assertSame(['id' => 1], $response->data['data']);

        $call = $transport->calls[0];
        self::assertSame('POST', $call['method']);
        self::assertSame(self::BASE . $path, $call['url']);
        foreach ($expectedKeys as $key) {
            self::assertArrayHasKey($key, $call['payload'], 'Thiếu field ' . $key);
        }
    }

    /**
     * @dataProvider endpointProvider
     *
     * @param array<string, mixed> $params
     * @param string[]             $expectedKeys
     */
    public function testEndpointMapsBusinessErrorFromBody(string $method, array $params, string $path, array $expectedKeys): void
    {
        $transport = (new MockTransport())->respondJson(409, [
            'timestamp' => 't',
            'code' => 409,
            'message' => 'Đã tồn tại',
            'errorDetails' => [],
        ]);
        $client = new PaySwitchClient(new PaySwitchConfig(self::BASE), $transport);

        try {
            $client->{$method}($params);
            self::fail('Phải ném BusinessException');
        } catch (BusinessException $e) {
            self::assertSame('409', $e->getErrorCode());
            self::assertSame(409, $e->getHttpStatus());
        }
    }

    public function testHealthEndpointsUseGet(): void
    {
        $transport = (new MockTransport())
            ->respond(200, '/api')
            ->respond(200, 'Health Check OK !!!')
            ->respond(200, '{"openapi":"3.0.1"}');
        $client = new PaySwitchClient(new PaySwitchConfig(self::BASE), $transport);

        self::assertSame('/api', $client->home()->data);
        self::assertSame('Health Check OK !!!', $client->healthCheck()->data);
        self::assertSame('{"openapi":"3.0.1"}', $client->apiDocs()->data);

        self::assertSame(self::BASE . '/', $transport->calls[0]['url']);
        self::assertSame(self::BASE . '/healthcheck', $transport->calls[1]['url']);
        self::assertSame(self::BASE . '/api-docs', $transport->calls[2]['url']);
        foreach ($transport->calls as $call) {
            self::assertSame('GET', $call['method']);
        }
    }
}
