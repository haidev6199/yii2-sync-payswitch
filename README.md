# haidev6199/yii2-payswitch

Thư viện PHP/Yii2 giao tiếp với module PaySwitch qua HTTP API nội bộ: quản lý merchant, acquirer, reader (thiết bị POS), MID/TID và health check.

- Namespace: `Haidev6199\PaySwitch\`
- PHP: `^7.3` (đã chạy test trên PHP 8.3, 8.5)
- Yii2: `yiisoft/yii2 ^2.0.14`, `yiisoft/yii2-httpclient ^2.0.5`
- License: MIT

Mọi API được gọi bằng **mảng tham số**, ví dụ:

```php
$response = Yii::$app->payswitch->getMerchant(['merchantId' => 42]);
```

## Mục lục

1. [Bắt đầu nhanh](#1-bắt-đầu-nhanh)
2. [Cài đặt](#2-cài-đặt)
3. [Cấu hình](#3-cấu-hình)
4. [Sử dụng](#4-sử-dụng)
5. [Ví dụ cho từng API](#5-ví-dụ-cho-từng-api)
6. [Xử lý lỗi](#6-xử-lý-lỗi)
7. [Dùng trong controller](#7-dùng-trong-controller)
8. [Kiểm thử](#8-kiểm-thử)
9. [Bảo mật](#9-bảo-mật)
10. [Xử lý sự cố](#10-xử-lý-sự-cố)
11. [Tài liệu liên quan và publish](#11-tài-liệu-liên-quan-và-publish)

## 1. Bắt đầu nhanh

**Bước 1: cài package**

```bash
composer require haidev6199/yii2-payswitch
```

**Bước 2: khai báo địa chỉ server** (biến môi trường, không ghi vào source)

```bash
PAYSWITCH_BASE_URL=https://pay-switch-uat.quikpay.vn
```

**Bước 3: đăng ký component** trong `config/web.php` (và `config/console.php` nếu dùng trong console):

```php
'components' => [
    'payswitch' => [
        'class' => \Haidev6199\PaySwitch\Components\PaySwitchComponent::class,
    ],
],
```

**Gọi thử:**

```php
Yii::$app->payswitch->healthCheck()->data;   // "Health Check OK !!!"

$response = Yii::$app->payswitch->getMerchant(['merchantId' => 42]);
$merchant = $response->data['data'];          // dữ liệu merchant PaySwitch trả về
```

## 2. Cài đặt

Môi trường cần có:

- PHP 7.3 trở lên, extension `json`, `curl` (khuyến nghị thêm `mbstring`)
- Composer 2.x
- Yii2 2.0.14 trở lên
- Server PaySwitch truy cập được từ mạng nội bộ/VPN

Cài từ Packagist:

```bash
composer require haidev6199/yii2-payswitch
```

Cài bản local vào project Yii2 khác bằng path repository (khi đang phát triển package), thêm vào `composer.json` của project:

```json
"repositories": [
    { "type": "path", "url": "../yii2-sync-payswitch", "options": { "symlink": true } }
]
```

```bash
composer require haidev6199/yii2-payswitch:@dev
```

Yii2 2.0.x cần `asset-packagist` trong `repositories` của project cài đặt:

```json
{ "type": "composer", "url": "https://asset-packagist.org" }
```

## 3. Cấu hình

### 3.1. Biến môi trường

| Biến | Bắt buộc | Mặc định | Ý nghĩa |
|---|---|---|---|
| `PAYSWITCH_BASE_URL` | Có | - | Dạng `http(s)://host[:port]`, ví dụ `https://pay-switch-uat.quikpay.vn` |
| `PAYSWITCH_TIMEOUT` | Không | `30` | Thời gian chờ phản hồi (giây) |
| `PAYSWITCH_CONNECT_TIMEOUT` | Không | `5` | Thời gian chờ kết nối (giây) |
| `PAYSWITCH_SSL_VERIFY` | Không | `true` | Kiểm tra chứng chỉ TLS khi dùng HTTPS |
| `PAYSWITCH_RETRY_READS` | Không | `true` | Retry 1 lần các API `get*` khi lỗi kết nối/timeout |

Ví dụ file `.env` (không commit):

```bash
PAYSWITCH_BASE_URL=https://pay-switch-uat.quikpay.vn
PAYSWITCH_TIMEOUT=30
PAYSWITCH_CONNECT_TIMEOUT=5
PAYSWITCH_SSL_VERIFY=true
```

Package đọc bằng `getenv()`. Nếu app không tự load `.env`, các biến phải được export bởi web server, Docker hoặc shell đang chạy lệnh.

### 3.2. Component Yii2

Mọi thuộc tính để `null` (hoặc bỏ trống) sẽ lấy từ biến môi trường tương ứng. Giá trị khai báo trong config được ưu tiên hơn env.

```php
'components' => [
    'payswitch' => [
        'class' => \Haidev6199\PaySwitch\Components\PaySwitchComponent::class,
        'baseUrl' => getenv('PAYSWITCH_BASE_URL') ?: null,
        'timeout' => 30,
        'connectTimeout' => 5,
        'sslVerify' => true,
        'retryReadOperations' => true,
    ],

    // Chỉ cần khi controller nhận body JSON (xem mục 7)
    'request' => [
        'parsers' => [
            'application/json' => \yii\web\JsonParser::class,
        ],
    ],
],
```

### 3.3. UAT và Production

Package không có môi trường mặc định; mỗi môi trường tự khai báo env.

```bash
# UAT
PAYSWITCH_BASE_URL=https://pay-switch-uat.quikpay.vn
PAYSWITCH_SSL_VERIFY=true

# Production
PAYSWITCH_BASE_URL=http://<prod-internal-host>:<port>
PAYSWITCH_TIMEOUT=30
PAYSWITCH_CONNECT_TIMEOUT=5
PAYSWITCH_SSL_VERIFY=true
```

Nếu server dùng HTTPS với chứng chỉ nội bộ, hãy cấu hình CA trust cho PHP/cURL trên máy chủ thay vì tắt `PAYSWITCH_SSL_VERIFY`.

## 4. Sử dụng

### 4.1. Nguyên tắc gọi

- Mỗi API là một method của `Yii::$app->payswitch`, nhận **một mảng**, key là tên field của PaySwitch.
- Chỉ cần truyền field bắt buộc và field muốn gửi. Không cần truyền `null` giữ chỗ.
- Field `null` hoặc chuỗi rỗng `''` **không được gửi** lên server.
- Key không thuộc API (ví dụ gõ sai `merchantID`) bị từ chối bằng `ValidationException`, request không được gửi.
- Dữ liệu được validate **trước khi gọi HTTP**. Sai định dạng → `ValidationException`.
- `merchantId` nhận số nguyên hoặc chuỗi số (`42` hoặc `"42"`), luôn gửi lên dạng số.
- Có sẵn hằng số cho giá trị cố định:

```php
use Haidev6199\PaySwitch\CommonStatus; // CommonStatus::ACTIVE, ::PENDING, ::SUSPENDED
use Haidev6199\PaySwitch\ConfigType;   // ConfigType::EMV_CONFIG, ConfigType::CAPK
```

### 4.2. Kết quả trả về: `ApiResponse`

Gọi thành công trả về `Haidev6199\PaySwitch\Response\ApiResponse`. Mọi lỗi được ném dưới dạng exception (xem mục 6), nên khi có `ApiResponse` thì luôn là thành công.

| Thuộc tính | Kiểu | Ý nghĩa |
|---|---|---|
| `success` | bool | `true` khi HTTP 2xx và body có `code = 0` (hoặc `"200"`) |
| `http_status` | int | HTTP status thực tế |
| `error_code` | ?string | Luôn `null` khi thành công |
| `message` | ?string | Luôn `null` khi thành công |
| `data` | mixed | Toàn bộ JSON body PaySwitch (`code`, `message`, `timestamp`, `data`) |

Dữ liệu nghiệp vụ nằm trong `data['data']`:

```php
$response = Yii::$app->payswitch->addMerchant([...]);
$merchantId = $response->data['data']['id'];
```

Quy tắc thành công: chỉ HTTP status là chưa đủ. Body phải có `code = 0` (server UAT trả số `0`; `"200"` của Postman collection cũ vẫn được chấp nhận). Body có `code` khác là lỗi nghiệp vụ, kể cả khi HTTP 200.

### 4.3. Danh sách API

Field có dấu `*` là bắt buộc. Định nghĩa đầy đủ (path, field, rule) nằm trong [src/Endpoints.php](src/Endpoints.php).

| Method | Endpoint | Field | Retry |
|---|---|---|---|
| `addMerchant` | `POST /api/merchant/add-merchant` | `username*`, `password*`, `merchantName*`, `shortName*`, `city*`, `ward*`, `address*`, `email`, `phone` | Không |
| `getMerchant` | `POST /api/merchant/get-merchant` | `merchantId*` | Có (1 lần) |
| `updateMerchant` | `POST /api/merchant/update-merchant` | `merchantId*`, `merchantName*`, `email`, `phone`, `city`, `ward`, `address` | Không |
| `addAcquirer` | `POST /api/merchant/add-acquirer` | `name*`, `description`, `status` | Không |
| `getAcquirer` | `POST /api/merchant/get-acquirer` | `name*` | Có (1 lần) |
| `addReader` | `POST /api/reader/add-reader` | `serialNumber*`, `status*`, `readerType*`, `merchantId*` | Không |
| `getReader` | `POST /api/reader/get-reader` | `serialNumber*` | Có (1 lần) |
| `resetConfigFlags` | `POST /api/reader/reset-config-flags` | `serialNumber` hoặc `allReaders`, `configType` | Không |
| `addSysTid` | `POST /api/mid-tid/add-sys-tid` | `sysTid*`, `sysMid*`, `pin*`, `merchantId*`, `address`, `acquirerTid`, `acquirerMid`, `acquirer`, `currency` | Không |
| `addAcquirerTid` | `POST /api/mid-tid/add-acquirer-tid` | `sysTid*`, `tid*`, `mid*`, `acquirer*`, `status*`, `currency` | Không |
| `getAcquirerTid` | `POST /api/mid-tid/get-acquirer-tid` | `tid*`, `acquirer*` | Có (1 lần) |
| `getSysTid` | `POST /api/mid-tid/get-sys-tid` | `sysTid*` | Có (1 lần) |
| `changeSysTidPin` | `POST /api/mid-tid/change-sys-tid-pin` | `sysTid*`, `newPin*` | Không |
| `updateSysTidStatus` | `POST /api/mid-tid/update-sys-tid-status` | `sysTid*`, `status*` | Không |
| `home` | `GET /` | - | Có (1 lần) |
| `healthCheck` | `GET /healthcheck` | - | Có (1 lần) |
| `apiDocs` | `GET /api-docs` | - | Có (1 lần), chỉ bật ở profile local/dev phía server |

### 4.4. Quy tắc giá trị

| Field | Quy tắc |
|---|---|
| `merchantId` | Số nguyên dương |
| `status` | `ACTIVE`, `PENDING` hoặc `SUSPENDED` (theo API docs của server) |
| `configType` | `EMV_CONFIG` hoặc `CAPK`; để trống = reset cả 2 cờ |
| `pin`, `newPin` | 6 đến 8 chữ số |
| `phone` | Đúng 10 chữ số |
| `email` | Đúng định dạng email |
| `currency` | 3 chữ in hoa theo ISO 4217, ví dụ `VND` |
| `address` (`addSysTid`) | Tối đa 255 ký tự |
| `sysTid`, `acquirerTid` (`addSysTid`) | Đúng 8 ký tự |
| `sysMid`, `acquirerMid` (`addSysTid`) | Đúng 15 ký tự |
| `allReaders` | Kiểu bool (`true`/`false`), không nhận chuỗi `"true"` |

Quy tắc liên quan nhiều field:

- `resetConfigFlags`: truyền **đúng một** trong `serialNumber` hoặc `allReaders = true`. `allReaders = false` được chấp nhận và không gửi lên server; khi đó `serialNumber` là bắt buộc.
- `addSysTid`: có `acquirerTid` thì bắt buộc có `acquirer`.

### 4.5. Gọi theo tên API và dùng client trực tiếp

Gọi theo tên API (tiện khi tên API là biến):

```php
Yii::$app->payswitch->call('getSysTid', ['sysTid' => 'ST000001']);
```

Dùng client không qua Yii component (script, queue job, test):

```php
use Haidev6199\PaySwitch\Client\PaySwitchClient;
use Haidev6199\PaySwitch\Config\PaySwitchConfig;

// Đọc từ biến môi trường
$client = new PaySwitchClient(PaySwitchConfig::fromEnv());

// Hoặc khai báo trực tiếp: baseUrl, timeout, connectTimeout, sslVerify, retryReadOperations
$client = new PaySwitchClient(new PaySwitchConfig('https://pay-switch-uat.quikpay.vn', 30, 5, true, true));

$client->getMerchant(['merchantId' => 42]);
```

Client không phụ thuộc `Yii::$app`, nhưng vẫn cần nạp class `Yii` (`vendor/yiisoft/yii2/Yii.php`) vì HTTP transport dùng `yii2-httpclient`.

## 5. Ví dụ cho từng API

Các ví dụ dưới đây gọi qua `Yii::$app->payswitch`. Thay bằng `$client` nếu dùng client trực tiếp.

### 5.1. Merchant

```php
// Tạo merchant
$response = Yii::$app->payswitch->addMerchant([
    'username' => 'merchant01',
    'password' => 'Passw0rd!',
    'merchantName' => 'Cua Hang ABC',
    'shortName' => 'ABC',
    'city' => 'Ho Chi Minh',
    'ward' => 'Phuong Ben Nghe',
    'address' => '123 Nguyen Hue',
    'email' => 'merchant01@example.com', // tùy chọn
    'phone' => '0912345678',             // tùy chọn, 10 chữ số
]);
$merchantId = $response->data['data']['id'];

// Xem merchant
Yii::$app->payswitch->getMerchant(['merchantId' => $merchantId]);

// Cập nhật: chỉ truyền field muốn đổi (merchantId, merchantName bắt buộc)
Yii::$app->payswitch->updateMerchant([
    'merchantId' => $merchantId,
    'merchantName' => 'Cua Hang ABC - Updated',
    'address' => '456 Le Loi',
]);

// Xem acquirer theo tên (không có → BusinessException 404)
Yii::$app->payswitch->getAcquirer(['name' => 'ACQ00000001']);

// Tạo acquirer (tên là duy nhất, trùng tên → BusinessException 409)
Yii::$app->payswitch->addAcquirer([
    'name' => 'ACQ00000001',
    'description' => 'Ngan hang thanh toan', // tùy chọn
    'status' => CommonStatus::ACTIVE,        // tùy chọn
]);
```

### 5.2. Reader (thiết bị POS)

```php
// Thêm reader cho merchant
Yii::$app->payswitch->addReader([
    'serialNumber' => 'SN0000000001',
    'status' => CommonStatus::ACTIVE,
    'readerType' => 'PAX_A920',
    'merchantId' => 42,
]);

// Xem reader
Yii::$app->payswitch->getReader(['serialNumber' => 'SN0000000001']);

// Reset cờ cấu hình cho 1 reader
$response = Yii::$app->payswitch->resetConfigFlags([
    'serialNumber' => 'SN0000000001',
    'configType' => ConfigType::EMV_CONFIG, // bỏ trống = reset cả 2 cờ
]);
$resetCount = $response->data['data']['resetCount'];

// Reset cho TẤT CẢ reader (ảnh hưởng toàn hệ thống, cân nhắc kỹ)
Yii::$app->payswitch->resetConfigFlags(['allReaders' => true, 'configType' => ConfigType::CAPK]);
```

### 5.3. MID / TID

```php
// Thêm SYS TID (kèm acquirer TID tùy chọn)
Yii::$app->payswitch->addSysTid([
    'sysTid' => 'ST000001',          // 8 ký tự
    'sysMid' => 'SM0000000000001',   // 15 ký tự
    'pin' => '123456',               // 6-8 chữ số
    'merchantId' => 42,
    'address' => '123 Nguyen Hue, Ho Chi Minh',
    'acquirerTid' => 'T0000001',      // tùy chọn, 8 ký tự; nếu có thì phải có acquirer
    'acquirerMid' => 'M00000000000001', // 15 ký tự
    'acquirer' => 'ACQ00000001',
    'currency' => 'VND',
]);

// Xem SYS TID
Yii::$app->payswitch->getSysTid(['sysTid' => 'ST000001']);

// Gắn thêm acquirer TID vào SYS TID đã có
Yii::$app->payswitch->addAcquirerTid([
    'sysTid' => 'ST000001',
    'tid' => 'U00000002',
    'mid' => 'M00000001',
    'acquirer' => 'ACQ00000001',
    'status' => CommonStatus::ACTIVE,
    'currency' => 'VND',              // tùy chọn
]);

// Xem acquirer TID
Yii::$app->payswitch->getAcquirerTid(['tid' => 'U00000002', 'acquirer' => 'ACQ00000001']);

// Đổi PIN
Yii::$app->payswitch->changeSysTidPin(['sysTid' => 'ST000001', 'newPin' => '654321']);

// Khóa / mở SYS TID
Yii::$app->payswitch->updateSysTidStatus(['sysTid' => 'ST000001', 'status' => CommonStatus::SUSPENDED]);
```

### 5.4. Health

Các API health không dùng JSON envelope; `data` là chuỗi server trả về.

```php
Yii::$app->payswitch->home()->data;        // "/api"
Yii::$app->payswitch->healthCheck()->data; // "Health Check OK !!!"
Yii::$app->payswitch->apiDocs()->data;     // JSON OpenAPI (chỉ có ở môi trường dev)
```

### 5.5. Payload và response mẫu

Lời gọi `addSysTid` ở mục 5.3 gửi lên payload:

```json
{
  "sysTid": "ST000001",
  "sysMid": "SM0000000000001",
  "pin": "123456",
  "merchantId": 42,
  "address": "123 Nguyen Hue, Ho Chi Minh",
  "acquirerTid": "T0000001",
  "acquirerMid": "M00000000000001",
  "acquirer": "ACQ00000001",
  "currency": "VND"
}
```

Response thành công (`$response->data`):

```json
{
  "code": 0,
  "message": "Success",
  "timestamp": "2026-11-18T10:00:00",
  "data": { "sysTid": "ST000001", "acquirerTid": "T0000001" }
}
```

Response lỗi nghiệp vụ (ném `BusinessException`):

```json
{
  "timestamp": "2026-11-18T10:00:00",
  "code": 404,
  "message": "Merchant không tồn tại",
  "errorDetails": []
}
```

## 6. Xử lý lỗi

Mọi exception kế thừa `Haidev6199\PaySwitch\Exceptions\PaySwitchException`.

| Exception | Khi nào | Thông tin thêm |
|---|---|---|
| `ConfigurationException` | Thiếu/sai base URL, timeout không hợp lệ | - |
| `ValidationException` | Dữ liệu sai, key lạ, API không tồn tại. **Không gửi request** | `getErrors()` |
| `ConnectionException` | Không kết nối được tới server | - |
| `TimeoutException` | Hết thời gian chờ | - |
| `HttpException` | HTTP 4xx/5xx, body không có `code` + `message` | `getHttpStatus()`, `getRawBody()` |
| `BusinessException` | Body có `code` khác `0`/`"200"` (kể cả HTTP 200), hoặc HTTP 4xx/5xx có `code` + `message` | `getErrorCode()`, `getHttpStatus()`, `getErrorDetails()`, `getRawBody()` |
| `InvalidResponseException` | HTTP 2xx nhưng body không phải JSON hoặc thiếu `code`/`message` | `getHttpStatus()`, `getRawBody()` |

Mẫu xử lý:

```php
use Haidev6199\PaySwitch\Exceptions\BusinessException;
use Haidev6199\PaySwitch\Exceptions\ConnectionException;
use Haidev6199\PaySwitch\Exceptions\PaySwitchException;
use Haidev6199\PaySwitch\Exceptions\TimeoutException;
use Haidev6199\PaySwitch\Exceptions\ValidationException;

try {
    $response = Yii::$app->payswitch->addAcquirer(['name' => 'ACQ1']);
} catch (ValidationException $e) {
    $e->getErrors();      // ["name là bắt buộc.", ...] — trả 422 cho client
} catch (BusinessException $e) {
    $e->getErrorCode();   // ví dụ "409"
    $e->getMessage();     // thông báo từ PaySwitch
} catch (TimeoutException | ConnectionException $e) {
    // mạng nội bộ có vấn đề — trả 503
    // API add/update/change KHÔNG tự retry: kiểm tra trạng thái trên PaySwitch trước khi gửi lại
} catch (PaySwitchException $e) {
    // lỗi khác của package (HttpException, InvalidResponseException...) — trả 502
}
```

Thông báo trong `ValidationException` không chứa giá trị đầu vào (không lộ password/pin).
Với lỗi dữ liệu phía server (HTTP 400), `BusinessException::getErrorDetails()` trả chi tiết theo field (`errorDetails` trong body).
`getRawBody()` chỉ dùng để debug nội bộ; không đưa vào log hoặc phản hồi cho người dùng cuối.

## 7. Dùng trong controller

[examples/PaySwitchController.php](examples/PaySwitchController.php) là controller mẫu có đủ 14 API. Body JSON của request được truyền thẳng vào extension, lỗi được gom về một hàm `respond()`:

```php
public function actionUpdateMerchant(): Response
{
    return $this->respond(function () {
        return Yii::$app->payswitch->updateMerchant(Yii::$app->request->getBodyParams());
    });
}
```

Cách dùng:

1. Copy file vào `controllers/` của app, sửa namespace nếu cần.
2. Bật `JsonParser` cho `request` (mục 3.2).
3. Gọi theo route mặc định của Yii: `POST /pay-switch/<tên-api>`.

```bash
curl -X POST https://app.local/pay-switch/update-merchant \
     -H 'Content-Type: application/json' \
     -d '{"merchantId": 42, "merchantName": "Cua Hang ABC", "address": "456 Le Loi"}'
```

| Kết quả | HTTP | Body |
|---|---|---|
| Thành công | 200 | `{"success": true, "data": {...}}` |
| `ValidationException` | 422 | `{"success": false, "errors": [...]}` |
| `BusinessException` | 422 | `{"success": false, "error_code": "...", "message": "..."}` |
| Timeout / mất kết nối | 503 | `{"success": false, "message": "..."}` |
| Lỗi khác | 502 | `{"success": false, "message": "..."}` |

Controller mẫu tắt CSRF vì là API JSON. Khi dùng thật cần thêm xác thực (token, IP whitelist...).

## 8. Kiểm thử

### 8.1. Unit test (không gọi server)

```bash
composer install
vendor/bin/phpunit                          # toàn bộ
vendor/bin/phpunit --testsuite Unit         # cấu hình, validation, parse response, retry, timeout
vendor/bin/phpunit --testsuite Integration  # 14 API với phản hồi giả lập: đúng path, payload, lỗi nghiệp vụ
```

### 8.2. Smoke test với server thật

[examples/smoke_test.php](examples/smoke_test.php) gọi lần lượt toàn bộ API lên server thật và in PASS/FAIL.

**Bước 1:** tạo file `.env` ở thư mục gốc package (đã có trong `.gitignore`, script tự đọc):

```bash
PAYSWITCH_BASE_URL=https://pay-switch-uat.quikpay.vn
PAYSWITCH_TIMEOUT=30
PAYSWITCH_SSL_VERIFY=true
```

Hoặc truyền trực tiếp: `PAYSWITCH_BASE_URL=https://pay-switch-uat.quikpay.vn php examples/smoke_test.php`.

**Bước 2:** chạy

```bash
# Chỉ đọc, an toàn: health, các API get* với dữ liệu không tồn tại, validation
php examples/smoke_test.php

# Thêm các API add/update/change/reset — TẠO DỮ LIỆU THẬT, chỉ dùng UAT
php examples/smoke_test.php --write

# Dùng merchant/acquirer đã có thay vì tạo mới
php examples/smoke_test.php --write --merchant-id=42 --acquirer=ACQ_DA_CO
```

**Đọc kết quả:**

```
[PASS] getMerchant(999999999)                          85ms
       expect=BusinessException got=BusinessException
       http=404 code=404 message=Merchant không tồn tại
```

- `PASS`: đúng kỳ vọng. Với case "không tồn tại" hoặc dữ liệu sai, kỳ vọng chính là exception.
- `FAIL`: khác kỳ vọng; xem `got=` và dòng chi tiết.
- `SKIP`: bỏ qua do bước tạo dữ liệu trước đó thất bại, hoặc server không bật `apiDocs`.
- Dòng cuối là tổng `PASS / FAIL / SKIP`. Có FAIL thì exit code là `1`.

Lưu ý:

- **Không chạy `--write` trên production.**
- Dữ liệu tạo ra có hậu tố thời gian để không trùng giữa các lần chạy.
- Script không gọi `resetConfigFlags` với `allReaders = true`.

### 8.3. Thêm dữ liệu cho 1 merchant

[examples/seed_data.php](examples/seed_data.php) gọi API theo thứ tự: acquirer (nếu chưa có) → merchant → SYS TID kèm acquirer TID → reader.

1. Sửa mảng `$data` ở đầu file (acquirer, merchant, sysTid, reader). `merchantId` và tên acquirer được tự điền vào các bước sau.
2. Kiểm tra dữ liệu, không gọi API (password và pin được che khi in):

   ```bash
   php examples/seed_data.php --dry-run
   ```

3. Chạy thật (script hỏi xác nhận `y/N`; thêm `--yes` để bỏ qua câu hỏi):

   ```bash
   php examples/seed_data.php
   ```

Kết quả mỗi bước là `CREATED`, `EXISTS` hoặc `FAILED`; cuối cùng in tóm tắt merchantId, sysTid, acquirerTid, serialNumber.

- Acquirer được kiểm tra bằng `getAcquirer` trước khi thêm.
- Chạy lại không tạo trùng: acquirer, SYS TID, acquirer TID, reader đã có được bỏ qua (`EXISTS`).
- Merchant không tra được theo username: sau lần chạy đầu, điền `merchantId` in ra vào `$data['merchant']['merchantId']` để lần sau dùng merchant đó thay vì tạo mới.
- Nếu SYS TID đã có nhưng acquirer TID chưa có, script gọi `addAcquirerTid` để gắn thêm.
- Chưa có thông tin reader: để `'reader' => null`, bước reader được bỏ qua (`SKIP`). Khi có, điền khối reader và `merchantId` rồi chạy lại: các bước trước báo `EXISTS`, chỉ reader được tạo.
- Gặp lỗi ở bước nào thì dừng ngay ở bước đó. Lỗi timeout/kết nối khi thêm: kiểm tra trên PaySwitch trước khi chạy lại.

Kịch bản test thủ công chi tiết: [docs/MANUAL_TEST.md](docs/MANUAL_TEST.md).

## 9. Bảo mật

- Không hardcode URL, token, password hay secret. Chỉ đọc từ env hoặc config.
- SSL verify bật mặc định. Chỉ tắt (`PAYSWITCH_SSL_VERIFY=false`) khi có chủ đích.
- Không log header, body, `password`, `pin`, `newPin`. Package không ghi log dữ liệu nghiệp vụ.
- API tạo/sửa (`add*`, `update*`, `change*`, `reset*`) không tự retry vì chưa có cơ chế idempotency. Khi timeout, ứng dụng phải kiểm tra trạng thái trên PaySwitch trước khi gửi lại.

## 10. Xử lý sự cố

| Hiện tượng | Nguyên nhân | Cách sửa |
|---|---|---|
| `ConfigurationException: Thiếu cấu hình base URL` | Chưa khai báo `PAYSWITCH_BASE_URL` | Tạo `.env` hoặc export biến trước khi chạy / reload web server |
| `ConfigurationException: Base URL không hợp lệ` | Thiếu `http(s)://` hoặc có khoảng trắng thừa | Dạng đúng: `https://pay-switch-uat.quikpay.vn` |
| `ValidationException: ... không phải field hợp lệ` | Gõ sai tên field | Đối chiếu tên field ở mục 4.3 |
| `ConnectionException` | Không truy cập được host (VPN, DNS, firewall) | Kiểm tra `curl <base-url>/healthcheck` |
| `TimeoutException` | Server phản hồi chậm | Tăng `PAYSWITCH_TIMEOUT` |
| `InvalidResponseException` | Server trả HTML thay vì JSON | Kiểm tra URL, proxy, gateway |
| `BusinessException` | PaySwitch từ chối nghiệp vụ | Đọc `getErrorCode()` và `getMessage()` |
| IDE báo `Expected type ...Request\...` | IDE còn giữ index cũ (trước khi chuyển sang gọi bằng mảng) | VS Code: `Ctrl+Shift+P` → *Intelephense: Index workspace* |

## 11. Tài liệu liên quan và publish

- Định nghĩa API, field, rule: [src/Endpoints.php](src/Endpoints.php)
- Logic validate: [src/Validator.php](src/Validator.php)
- Cấu hình mẫu: [examples/config/web.php](examples/config/web.php)
- Controller mẫu: [examples/PaySwitchController.php](examples/PaySwitchController.php)
- Smoke test: [examples/smoke_test.php](examples/smoke_test.php)
- Thêm dữ liệu cho 1 merchant: [examples/seed_data.php](examples/seed_data.php)
- Test thủ công trong app `bidv-vinat`: [docs/MANUAL_TEST.md](docs/MANUAL_TEST.md)

Package được publish lên Packagist với tên `haidev6199/yii2-payswitch`.
