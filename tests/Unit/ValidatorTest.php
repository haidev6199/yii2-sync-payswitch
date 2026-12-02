<?php

namespace Haidev6199\PaySwitch\Tests\Unit;

use Haidev6199\PaySwitch\Exceptions\ValidationException;
use Haidev6199\PaySwitch\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    /**
     * @param array<string, mixed> $params
     *
     * @return string[] danh sách lỗi; rỗng nếu hợp lệ
     */
    private static function errors(string $endpoint, array $params): array
    {
        try {
            Validator::payload($endpoint, $params);

            return [];
        } catch (ValidationException $e) {
            return $e->getErrors();
        }
    }

    private static function merchant(array $override = []): array
    {
        return array_merge([
            'username' => 'merchant01',
            'password' => 'Passw0rd!',
            'merchantName' => 'Cua Hang ABC',
            'shortName' => 'ABC',
            'city' => 'Ho Chi Minh',
            'ward' => 'Phuong Ben Nghe',
            'address' => '123 Nguyen Hue',
            'email' => 'merchant01@example.com',
            'phone' => '0912345678',
        ], $override);
    }

    public function testValidAddMerchantPasses(): void
    {
        self::assertSame([], self::errors('addMerchant', self::merchant()));
    }

    public function testUnknownKeyIsRejected(): void
    {
        $errors = self::errors('getMerchant', ['merchantID' => 1, 'merchantId' => 1]);

        self::assertCount(1, $errors);
        self::assertStringContainsString('merchantID', $errors[0]);
    }

    public function testUnknownEndpointIsRejected(): void
    {
        self::assertNotEmpty(self::errors('deleteMerchant', []));
    }

    public function testMerchantIdAcceptsNumericStringAndIsSentAsInt(): void
    {
        self::assertSame(['merchantId' => 42], Validator::payload('getMerchant', ['merchantId' => '42']));
        self::assertNotEmpty(self::errors('getMerchant', ['merchantId' => 0]));
        self::assertNotEmpty(self::errors('getMerchant', ['merchantId' => '4a']));
        self::assertNotEmpty(self::errors('getMerchant', []));
    }

    public function testAddMerchantRequiresCityWardAddress(): void
    {
        self::assertNotEmpty(self::errors('addMerchant', self::merchant(['city' => ''])));
        self::assertNotEmpty(self::errors('addMerchant', self::merchant(['ward' => ' '])));
        self::assertNotEmpty(self::errors('addMerchant', self::merchant(['address' => null])));
    }

    public function testAddMerchantPhoneMustBeTenDigits(): void
    {
        self::assertNotEmpty(self::errors('addMerchant', self::merchant(['phone' => '0912'])));
    }

    public function testOptionalBlankFieldsAreOmittedAndOrderIsKept(): void
    {
        $payload = Validator::payload('addMerchant', self::merchant(['email' => null, 'phone' => '']));

        self::assertArrayNotHasKey('email', $payload);
        self::assertArrayNotHasKey('phone', $payload);
        self::assertSame(
            ['username', 'password', 'merchantName', 'shortName', 'city', 'ward', 'address'],
            array_keys($payload)
        );
    }

    public function testUpdateMerchantRejectsInvalidEmail(): void
    {
        self::assertNotEmpty(self::errors('updateMerchant', ['merchantId' => 1, 'merchantName' => 'N', 'email' => 'not-an-email']));
    }

    public function testErrorMessagesDoNotLeakValues(): void
    {
        $errors = self::errors('addSysTid', ['sysTid' => 'ST000001', 'sysMid' => 'SM0000000000001', 'pin' => '99x99', 'merchantId' => 1]);

        self::assertNotEmpty($errors);
        self::assertStringNotContainsString('99x99', implode(' ', $errors));
    }

    public function testAddAcquirerRejectsUnknownStatus(): void
    {
        self::assertNotEmpty(self::errors('addAcquirer', ['name' => 'ACQ1', 'status' => 'UNKNOWN']));
        self::assertSame([], self::errors('addAcquirer', ['name' => 'ACQ1', 'status' => 'ACTIVE']));
    }

    public function testStatusFollowsServerEnum(): void
    {
        // API docs server: ACTIVE | PENDING | SUSPENDED (không có INACTIVE)
        foreach (['ACTIVE', 'PENDING', 'SUSPENDED'] as $status) {
            self::assertSame([], self::errors('updateSysTidStatus', ['sysTid' => 'ST1', 'status' => $status]));
        }
        self::assertNotEmpty(self::errors('addReader', [
            'serialNumber' => 'SN1', 'status' => 'INACTIVE', 'readerType' => 'PAX_A920', 'merchantId' => 1,
        ]));
    }

    public function testSysTidPinAcceptsSixToEightDigits(): void
    {
        $make = function (string $pin): array {
            return self::errors('addSysTid', ['sysTid' => 'ST000001', 'sysMid' => 'SM0000000000001', 'pin' => $pin, 'merchantId' => 1]);
        };

        self::assertNotEmpty($make('12345'));
        self::assertSame([], $make('123456'));
        self::assertSame([], $make('12345678'));
        self::assertNotEmpty($make('123456789'));
        self::assertNotEmpty($make('1234a6'));
    }

    public function testAcquirerTidRequiresAcquirer(): void
    {
        self::assertNotEmpty(self::errors('addSysTid', [
            'sysTid' => 'ST000001', 'sysMid' => 'SM0000000000001', 'pin' => '123456', 'merchantId' => 1,
            'acquirerTid' => 'T0000001', 'acquirerMid' => 'M00000000000001',
        ]));
    }

    public function testAddSysTidLengthsFollowServerSchema(): void
    {
        $valid = [
            'sysTid' => 'STBTID01', 'sysMid' => 'STBMID000000001', 'pin' => '123456', 'merchantId' => 3,
            'acquirerTid' => '20260518', 'acquirerMid' => '202605000000018', 'acquirer' => 'ACQ_STB',
        ];
        self::assertSame([], self::errors('addSysTid', $valid));

        // Lỗi thực tế trên UAT: sysMid 8 ký tự → server trả 400
        self::assertSame(['sysMid phải dài đúng 15 ký tự.'], self::errors('addSysTid', ['sysMid' => 'STBMID01'] + $valid));
        self::assertNotEmpty(self::errors('addSysTid', ['sysTid' => 'ST1'] + $valid));
        self::assertNotEmpty(self::errors('addSysTid', ['acquirerTid' => '202605181'] + $valid));
        self::assertNotEmpty(self::errors('addSysTid', ['acquirerMid' => '20260500000001'] + $valid));
    }

    public function testAddSysTidRejectsInvalidCurrency(): void
    {
        self::assertNotEmpty(self::errors('addSysTid', [
            'sysTid' => 'ST000001', 'sysMid' => 'SM0000000000001', 'pin' => '123456', 'merchantId' => 1, 'currency' => 'XXY1',
        ]));
    }

    public function testAddSysTidAddressLimitIs255Characters(): void
    {
        $base = ['sysTid' => 'ST000001', 'sysMid' => 'SM0000000000001', 'pin' => '123456', 'merchantId' => 1];

        self::assertNotEmpty(self::errors('addSysTid', $base + ['address' => str_repeat('a', 256)]));
        self::assertSame([], self::errors('addSysTid', $base + ['address' => str_repeat('a', 255)]));
    }

    public function testAddAcquirerTidValidatesCurrencyAndStatus(): void
    {
        $base = ['sysTid' => 'ST1', 'tid' => 'T1', 'mid' => 'M1', 'acquirer' => 'ACQ'];

        // Validation phía client chỉ kiểm tra định dạng [A-Z]{3}; mã ISO hợp lệ do server kiểm tra
        self::assertNotEmpty(self::errors('addAcquirerTid', $base + ['status' => 'ACTIVE', 'currency' => 'usd']));
        self::assertNotEmpty(self::errors('addAcquirerTid', $base + ['status' => 'BAD']));
        self::assertSame([], self::errors('addAcquirerTid', $base + ['status' => 'ACTIVE']));
    }

    public function testResetFlagsRequiresExactlyOneTarget(): void
    {
        self::assertNotEmpty(self::errors('resetConfigFlags', []));
        self::assertNotEmpty(self::errors('resetConfigFlags', ['allReaders' => false]));
        self::assertNotEmpty(self::errors('resetConfigFlags', ['serialNumber' => 'SN1', 'allReaders' => true]));
        self::assertSame([], self::errors('resetConfigFlags', ['allReaders' => true]));
    }

    public function testResetFlagsAllReadersMustBeBool(): void
    {
        self::assertNotEmpty(self::errors('resetConfigFlags', ['allReaders' => 'true']));
    }

    public function testResetFlagsAllReadersFalseWithSerialIsValidAndNotSent(): void
    {
        self::assertSame(
            ['serialNumber' => 'SN1'],
            Validator::payload('resetConfigFlags', ['serialNumber' => 'SN1', 'allReaders' => false])
        );
    }

    public function testResetFlagsEmptyConfigTypeIsOmitted(): void
    {
        self::assertSame(
            ['allReaders' => true],
            Validator::payload('resetConfigFlags', ['allReaders' => true, 'configType' => ''])
        );
    }

    public function testResetFlagsRejectsUnknownConfigType(): void
    {
        self::assertNotEmpty(self::errors('resetConfigFlags', ['serialNumber' => 'SN1', 'configType' => 'OTHER']));
    }

    public function testChangePinValidatesNewPin(): void
    {
        self::assertNotEmpty(self::errors('changeSysTidPin', ['sysTid' => 'ST1', 'newPin' => '12']));
        self::assertSame([], self::errors('changeSysTidPin', ['sysTid' => 'ST1', 'newPin' => '654321']));
    }

    public function testUpdateSysTidStatusRejectsUnknownStatus(): void
    {
        self::assertNotEmpty(self::errors('updateSysTidStatus', ['sysTid' => 'ST1', 'status' => 'DELETED']));
    }

    public function testNonScalarValueIsRejected(): void
    {
        self::assertNotEmpty(self::errors('getSysTid', ['sysTid' => ['ST1']]));
    }
}
