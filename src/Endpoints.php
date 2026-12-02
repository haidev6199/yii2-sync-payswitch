<?php

namespace Haidev6199\PaySwitch;

use Haidev6199\PaySwitch\Exceptions\ValidationException;

/**
 * Khai báo các API PaySwitch: path, có phải endpoint chỉ đọc (được retry) và danh sách field + rule.
 *
 * Thứ tự field là thứ tự key trong payload gửi lên.
 * Rule (xem Validator): required, id, bool, email, phone, pin, status, currency, configType, max:N, len:N.
 * Độ dài theo API docs của server (/api-docs).
 */
final class Endpoints
{
    private const MAP = [
        // ---- Merchant ----
        'addMerchant' => [
            'path' => '/api/merchant/add-merchant',
            'readOnly' => false,
            'fields' => [
                'username' => ['required'],
                'password' => ['required'],
                'merchantName' => ['required'],
                'shortName' => ['required'],
                'email' => ['email'],
                'phone' => ['phone'],
                'city' => ['required'],
                'ward' => ['required'],
                'address' => ['required'],
            ],
        ],
        'getMerchant' => [
            'path' => '/api/merchant/get-merchant',
            'readOnly' => true,
            'fields' => [
                'merchantId' => ['required', 'id'],
            ],
        ],
        'updateMerchant' => [
            'path' => '/api/merchant/update-merchant',
            'readOnly' => false,
            'fields' => [
                'merchantId' => ['required', 'id'],
                'merchantName' => ['required'],
                'email' => ['email'],
                'phone' => ['phone'],
                'city' => [],
                'ward' => [],
                'address' => [],
            ],
        ],
        'addAcquirer' => [
            'path' => '/api/merchant/add-acquirer',
            'readOnly' => false,
            'fields' => [
                'name' => ['required'],
                'description' => [],
                'status' => ['status'],
            ],
        ],
        'getAcquirer' => [
            'path' => '/api/merchant/get-acquirer',
            'readOnly' => true,
            'fields' => [
                'name' => ['required'],
            ],
        ],

        // ---- Reader ----
        'addReader' => [
            'path' => '/api/reader/add-reader',
            'readOnly' => false,
            'fields' => [
                'serialNumber' => ['required'],
                'status' => ['required', 'status'],
                'readerType' => ['required'],
                'merchantId' => ['required', 'id'],
            ],
        ],
        'getReader' => [
            'path' => '/api/reader/get-reader',
            'readOnly' => true,
            'fields' => [
                'serialNumber' => ['required'],
            ],
        ],
        // Truyền đúng một trong: serialNumber, hoặc allReaders = true. configType trống = reset cả 2 cờ.
        'resetConfigFlags' => [
            'path' => '/api/reader/reset-config-flags',
            'readOnly' => false,
            'fields' => [
                'serialNumber' => [],
                'allReaders' => ['bool'],
                'configType' => ['configType'],
            ],
        ],

        // ---- MID / TID ----
        // acquirerTid yêu cầu kèm acquirer. sysTid/acquirerTid đúng 8 ký tự, sysMid/acquirerMid đúng 15 ký tự.
        'addSysTid' => [
            'path' => '/api/mid-tid/add-sys-tid',
            'readOnly' => false,
            'fields' => [
                'sysTid' => ['required', 'len:8'],
                'sysMid' => ['required', 'len:15'],
                'pin' => ['required', 'pin'],
                'merchantId' => ['required', 'id'],
                'address' => ['max:255'],
                'acquirerTid' => ['len:8'],
                'acquirerMid' => ['len:15'],
                'acquirer' => [],
                'currency' => ['currency'],
            ],
        ],
        'addAcquirerTid' => [
            'path' => '/api/mid-tid/add-acquirer-tid',
            'readOnly' => false,
            'fields' => [
                'sysTid' => ['required'],
                'tid' => ['required'],
                'mid' => ['required'],
                'acquirer' => ['required'],
                'status' => ['required', 'status'],
                'currency' => ['currency'],
            ],
        ],
        'getAcquirerTid' => [
            'path' => '/api/mid-tid/get-acquirer-tid',
            'readOnly' => true,
            'fields' => [
                'tid' => ['required'],
                'acquirer' => ['required'],
            ],
        ],
        'getSysTid' => [
            'path' => '/api/mid-tid/get-sys-tid',
            'readOnly' => true,
            'fields' => [
                'sysTid' => ['required'],
            ],
        ],
        'changeSysTidPin' => [
            'path' => '/api/mid-tid/change-sys-tid-pin',
            'readOnly' => false,
            'fields' => [
                'sysTid' => ['required'],
                'newPin' => ['required', 'pin'],
            ],
        ],
        'updateSysTidStatus' => [
            'path' => '/api/mid-tid/update-sys-tid-status',
            'readOnly' => false,
            'fields' => [
                'sysTid' => ['required'],
                'status' => ['required', 'status'],
            ],
        ],
    ];

    /**
     * @return array{path: string, readOnly: bool, fields: array<string, string[]>}
     *
     * @throws ValidationException endpoint không tồn tại
     */
    public static function get(string $name): array
    {
        if (!isset(self::MAP[$name])) {
            throw new ValidationException([sprintf('Endpoint "%s" không được hỗ trợ.', $name)]);
        }

        return self::MAP[$name];
    }

    /**
     * @return string[]
     */
    public static function names(): array
    {
        return array_keys(self::MAP);
    }
}
