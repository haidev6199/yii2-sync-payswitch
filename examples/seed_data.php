<?php

/**
 * Thêm dữ liệu cho 1 merchant lên PaySwitch theo thứ tự:
 *   1. Acquirer (nếu chưa có)
 *   2. Merchant
 *   3. SYS TID + acquirer TID
 *   4. Reader (có thể để 'reader' => null để tạo sau)
 *
 * Cách dùng:
 *   1. Sửa mảng $data bên dưới.
 *   2. php examples/seed_data.php --dry-run   # chỉ kiểm tra dữ liệu, không gọi API
 *   3. php examples/seed_data.php             # chạy thật (thêm --yes để bỏ qua câu hỏi xác nhận)
 *
 * Chạy lại nhiều lần không tạo trùng: acquirer/SYS TID/acquirer TID/reader đã có sẽ được bỏ qua (EXISTS).
 * Merchant không tra được theo username, nên sau lần chạy đầu hãy điền 'merchantId' để không tạo merchant mới.
 *
 * Cấu hình server đọc từ env PAYSWITCH_* (hoặc file .env ở root repo).
 */

use Haidev6199\PaySwitch\Client\PaySwitchClient;
use Haidev6199\PaySwitch\CommonStatus;
use Haidev6199\PaySwitch\Config\PaySwitchConfig;
use Haidev6199\PaySwitch\Exceptions\BusinessException;
use Haidev6199\PaySwitch\Exceptions\ConnectionException;
use Haidev6199\PaySwitch\Exceptions\PaySwitchException;
use Haidev6199\PaySwitch\Exceptions\TimeoutException;
use Haidev6199\PaySwitch\Exceptions\ValidationException;
use Haidev6199\PaySwitch\Validator;

// =====================================================================
// DỮ LIỆU CẦN THÊM — sửa ở đây. (*) = bắt buộc
// =====================================================================
$data = [
    'acquirer' => [
        'name' => 'ACQ_STB',                 // (*) tên duy nhất
        'description' => 'Ngan hang Sacombank',
        'status' => 'ACTIVE',              // ACTIVE | PENDING | SUSPENDED
    ],

    'merchant' => [
        'merchantId' => 6,                    // merchant đã tạo trên UAT; để null nếu muốn tạo merchant mới
        'username' => 'Merchant_stb',      // (*)
        'password' => '123456',            // (*)
        'merchantName' => 'Merchant_stb',    // (*)
        'shortName' => 'CHTEST',              // (*)
        'city' => 'Hanoi',              // (*)
        'ward' => 'Cau Giay',          // (*)
        'address' => '05 Pham Van Bach',        // (*)
        'email' => 'merchant_test01@example.com',
        'phone' => '0912345678',              // 10 chữ số
    ],

    // merchantId và acquirer được tự điền từ 2 bước trên
    'sysTid' => [
        'sysTid' => 'STBTID01',              // (*) đúng 8 ký tự
        'sysMid' => 'STBMID000000001',       // (*) đúng 15 ký tự — TODO: MOCKUP, sửa giá trị thật
        'pin' => '123456',                    // (*) 6-8 chữ số
        'address' => '123 Nguyen Hue, Ho Chi Minh',
        'acquirerTid' => '20260518',          // TID phía acquirer, đúng 8 ký tự
        'acquirerMid' => '202605000000018',          // MID phía acquirer, đúng 15 ký tự
        'currency' => 'VND',
    ],

    // merchantId được tự điền. Chưa có reader thì đặt 'reader' => null để bỏ qua bước 4.
    // TODO: dữ liệu MOCKUP — sửa serialNumber/readerType thật trước khi chạy.
    'reader' => [
        'serialNumber' => 'KZ432592600028',    // (*) số serial thiết bị
        'status' => 'ACTIVE',                 // (*) ACTIVE | PENDING | SUSPENDED
        'readerType' => 'KOZEN',           // (*) loại máy
    ],
];

// =====================================================================
// Khởi tạo
// =====================================================================
$root = dirname(__DIR__);

if (!is_file($root . '/vendor/autoload.php')) {
    fwrite(STDERR, "Chưa có vendor. Chạy: composer install\n");
    exit(2);
}
require $root . '/vendor/autoload.php';
require $root . '/vendor/yiisoft/yii2/Yii.php';

// Đọc .env (không ghi đè env đã có)
$envFile = $root . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        $value = trim($value, "\"'");
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . $value);
        }
    }
}

$options = getopt('', ['dry-run', 'yes', 'help']);
if (isset($options['help'])) {
    echo "Usage: php examples/seed_data.php [--dry-run] [--yes]\n";
    exit(0);
}
$dryRun = isset($options['dry-run']);

// =====================================================================
// Helpers
// =====================================================================

/** Ẩn field nhạy cảm khi in payload. */
function mask(array $payload): array
{
    foreach (['password', 'pin', 'newPin'] as $key) {
        if (isset($payload[$key])) {
            $payload[$key] = '***';
        }
    }

    return $payload;
}

function line(string $status, string $label, string $detail = ''): void
{
    printf("[%-7s] %-28s %s\n", $status, $label, $detail);
}

/** BusinessException báo "không tồn tại". */
function isNotFound(BusinessException $e): bool
{
    $code = strtoupper($e->getErrorCode());

    return $e->getHttpStatus() === 404 || $code === '404' || strpos($code, 'NOT_FOUND') !== false;
}

/** BusinessException báo "đã tồn tại / trùng". */
function isDuplicate(BusinessException $e): bool
{
    $code = strtoupper($e->getErrorCode());

    return $e->getHttpStatus() === 409 || $code === '409' || strpos($code, 'EXIST') !== false;
}

/** In lỗi chi tiết (không in raw body, password, pin) rồi dừng script. */
function fail(string $label, \Throwable $e, array $summary): void
{
    $detail = get_class($e);
    if ($e instanceof BusinessException) {
        $detail .= sprintf(' http=%d code=%s', $e->getHttpStatus(), $e->getErrorCode());
    }
    line('FAILED', $label, $detail . ': ' . $e->getMessage());

    if ($e instanceof ValidationException) {
        foreach ($e->getErrors() as $error) {
            echo "          - $error\n";
        }
    }
    if ($e instanceof BusinessException) {
        // Chi tiết lỗi theo field từ server (errorDetails), ví dụ khi HTTP 400
        foreach ($e->getErrorDetails() as $field => $message) {
            echo '          - ' . (is_string($field) ? $field . ': ' : '')
                . (is_scalar($message) ? $message : json_encode($message, JSON_UNESCAPED_UNICODE)) . "\n";
        }
    }
    if ($e instanceof TimeoutException || $e instanceof ConnectionException) {
        echo "          ! API add không tự retry. Kiểm tra trên PaySwitch xem bản ghi đã được tạo chưa trước khi chạy lại.\n";
    }

    printSummary($summary);
    exit(1);
}

function printSummary(array $summary): void
{
    echo "\n" . str_repeat('-', 60) . "\n";
    foreach ($summary as $key => $value) {
        printf("%-14s: %s\n", $key, $value === null ? '-' : $value);
    }
}

// =====================================================================
// Bước 0: kiểm tra toàn bộ dữ liệu trước khi gọi API
// =====================================================================
$merchantId = $data['merchant']['merchantId'] !== null && $data['merchant']['merchantId'] !== ''
    ? $data['merchant']['merchantId']
    : null;
$merchantPayload = $data['merchant'];
unset($merchantPayload['merchantId']);

$acquirerName = $data['acquirer']['name'];
$placeholderId = $merchantId !== null ? $merchantId : 1; // chỉ dùng để validate khi chưa có merchantId
$reader = is_array($data['reader']) ? $data['reader'] : []; // null = chưa có reader
$hasReader = !empty($reader['serialNumber']);

$checks = [
    'addAcquirer' => $data['acquirer'],
    'addMerchant' => $merchantPayload,
    'addSysTid' => array_merge($data['sysTid'], ['merchantId' => $placeholderId, 'acquirer' => $acquirerName]),
];
if ($hasReader) {
    $checks['addReader'] = array_merge($reader, ['merchantId' => $placeholderId]);
}

echo "Kiểm tra dữ liệu...\n";
$invalid = false;
foreach ($checks as $endpoint => $params) {
    if ($endpoint === 'addMerchant' && $merchantId !== null) {
        continue; // merchant đã có, không tạo
    }
    try {
        $payload = Validator::payload($endpoint, $params);
        line('OK', $endpoint, $dryRun ? json_encode(mask($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '');
    } catch (ValidationException $e) {
        $invalid = true;
        line('INVALID', $endpoint);
        foreach ($e->getErrors() as $error) {
            echo "          - $error\n";
        }
    }
}
if (!$hasReader) {
    line('SKIP', 'addReader', 'chưa khai báo reader');
}
if ($invalid) {
    echo "\nDữ liệu không hợp lệ, chưa gọi API nào. Sửa mảng \$data rồi chạy lại.\n";
    exit(1);
}
if ($dryRun) {
    echo "\n--dry-run: dữ liệu hợp lệ, không gọi API.\n";
    exit(0);
}

// =====================================================================
// Kết nối
// =====================================================================
try {
    $config = PaySwitchConfig::fromEnv();
} catch (PaySwitchException $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
    fwrite(STDERR, "Khai báo PAYSWITCH_BASE_URL trong .env hoặc: PAYSWITCH_BASE_URL=https://... php examples/seed_data.php\n");
    exit(2);
}
$client = new PaySwitchClient($config);

echo "\nServer: " . $config->getBaseUrl() . "\n";
if (stripos($config->getBaseUrl(), 'uat') === false) {
    echo "CẢNH BÁO: URL không phải UAT. Script sẽ TẠO DỮ LIỆU THẬT trên server này.\n";
}
if (!isset($options['yes'])) {
    echo "Tiếp tục? [y/N] ";
    $answer = strtolower(trim((string) fgets(STDIN)));
    if ($answer !== 'y' && $answer !== 'yes') {
        echo "Đã hủy.\n";
        exit(0);
    }
}
echo "\n";

$summary = [
    'acquirer' => $acquirerName,
    'merchantId' => $merchantId,
    'sysTid' => null,
    'acquirerTid' => null,
    'serialNumber' => null,
];

// =====================================================================
// Bước 1: Acquirer (đã có thì bỏ qua)
// =====================================================================
try {
    $client->getAcquirer(['name' => $acquirerName]);
    line('EXISTS', 'Acquirer', $acquirerName);
} catch (BusinessException $e) {
    if (!isNotFound($e)) {
        fail('Acquirer (kiểm tra)', $e, $summary);
    }
    try {
        $client->addAcquirer($data['acquirer']);
        line('CREATED', 'Acquirer', $acquirerName);
    } catch (BusinessException $e2) {
        if (!isDuplicate($e2)) {
            fail('Acquirer', $e2, $summary);
        }
        line('EXISTS', 'Acquirer', $acquirerName);
    } catch (PaySwitchException $e2) {
        fail('Acquirer', $e2, $summary);
    }
} catch (PaySwitchException $e) {
    fail('Acquirer (kiểm tra)', $e, $summary);
}

// =====================================================================
// Bước 2: Merchant
// =====================================================================
try {
    if ($merchantId !== null) {
        $client->getMerchant(['merchantId' => $merchantId]);
        line('EXISTS', 'Merchant', 'merchantId=' . $merchantId);
    } else {
        $response = $client->addMerchant($merchantPayload);
        $id = $response->data['data']['id'] ?? null;
        if (!is_numeric($id)) {
            line('FAILED', 'Merchant', 'Tạo xong nhưng response không có data.id; kiểm tra trên PaySwitch rồi điền merchantId.');
            printSummary($summary);
            exit(1);
        }
        $merchantId = (int) $id;
        $summary['merchantId'] = $merchantId;
        line('CREATED', 'Merchant', 'merchantId=' . $merchantId . ' (điền vào $data[\'merchant\'][\'merchantId\'] cho lần chạy sau)');
    }
} catch (PaySwitchException $e) {
    if ($e instanceof BusinessException && isDuplicate($e)) {
        echo "          ! Merchant đã tồn tại (trùng username?). Điền 'merchantId' trong \$data để dùng merchant có sẵn.\n";
    }
    fail('Merchant', $e, $summary);
}

// =====================================================================
// Bước 3: SYS TID + acquirer TID
// =====================================================================
$sys = $data['sysTid'];
$summary['sysTid'] = $sys['sysTid'];

$sysTidExists = true;
try {
    $client->getSysTid(['sysTid' => $sys['sysTid']]);
} catch (BusinessException $e) {
    if (!isNotFound($e)) {
        fail('SYS TID (kiểm tra)', $e, $summary);
    }
    $sysTidExists = false;
} catch (PaySwitchException $e) {
    fail('SYS TID (kiểm tra)', $e, $summary);
}

$hasAcquirerTid = isset($sys['acquirerTid']) && $sys['acquirerTid'] !== '';

if (!$sysTidExists) {
    try {
        // Tạo SYS TID kèm acquirer TID trong 1 lần gọi
        $client->addSysTid(array_merge($sys, ['merchantId' => $merchantId, 'acquirer' => $acquirerName]));
        line('CREATED', 'SYS TID', $sys['sysTid']);
        if ($hasAcquirerTid) {
            $summary['acquirerTid'] = $sys['acquirerTid'];
            line('CREATED', 'Acquirer TID', $sys['acquirerTid'] . ' @ ' . $acquirerName);
        }
    } catch (PaySwitchException $e) {
        fail('SYS TID', $e, $summary);
    }
} else {
    line('EXISTS', 'SYS TID', $sys['sysTid']);

    // SYS TID đã có: gắn acquirer TID nếu chưa có
    if ($hasAcquirerTid) {
        $summary['acquirerTid'] = $sys['acquirerTid'];
        try {
            $client->getAcquirerTid(['tid' => $sys['acquirerTid'], 'acquirer' => $acquirerName]);
            line('EXISTS', 'Acquirer TID', $sys['acquirerTid'] . ' @ ' . $acquirerName);
        } catch (BusinessException $e) {
            if (!isNotFound($e)) {
                fail('Acquirer TID (kiểm tra)', $e, $summary);
            }
            try {
                $client->addAcquirerTid([
                    'sysTid' => $sys['sysTid'],
                    'tid' => $sys['acquirerTid'],
                    'mid' => $sys['acquirerMid'] ?? null,
                    'acquirer' => $acquirerName,
                    'status' => CommonStatus::ACTIVE,
                    'currency' => $sys['currency'] ?? null,
                ]);
                line('CREATED', 'Acquirer TID', $sys['acquirerTid'] . ' @ ' . $acquirerName);
            } catch (PaySwitchException $e2) {
                fail('Acquirer TID', $e2, $summary);
            }
        } catch (PaySwitchException $e) {
            fail('Acquirer TID (kiểm tra)', $e, $summary);
        }
    }
}

// =====================================================================
// Bước 4: Reader
// =====================================================================
if ($hasReader) {
    $summary['serialNumber'] = $reader['serialNumber'];

    try {
        $client->getReader(['serialNumber' => $reader['serialNumber']]);
        line('EXISTS', 'Reader', $reader['serialNumber']);
    } catch (BusinessException $e) {
        if (!isNotFound($e)) {
            fail('Reader (kiểm tra)', $e, $summary);
        }
        try {
            $client->addReader(array_merge($reader, ['merchantId' => $merchantId]));
            line('CREATED', 'Reader', $reader['serialNumber']);
        } catch (PaySwitchException $e2) {
            fail('Reader', $e2, $summary);
        }
    } catch (PaySwitchException $e) {
        fail('Reader (kiểm tra)', $e, $summary);
    }
} else {
    line('SKIP', 'Reader', 'chưa khai báo, điền khối reader + merchantId rồi chạy lại');
}

printSummary($summary);
echo "\nHoàn tất.\n";
exit(0);
