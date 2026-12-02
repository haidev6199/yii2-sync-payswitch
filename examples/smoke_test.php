<?php

/**
 * Smoke test gọi API PaySwitch THẬT (UAT) qua PaySwitchClient.
 *
 * Cách chạy:
 *   php examples/smoke_test.php                          # chỉ endpoint đọc + validation (an toàn)
 *   php examples/smoke_test.php --write                  # thêm các endpoint add/update/change (CHỈ chạy UAT)
 *   php examples/smoke_test.php --write --merchant-id=42 --acquirer=ACQ_DA_CO
 *
 * Cấu hình đọc từ env PAYSWITCH_* (hoặc file .env ở root repo, không ghi đè env đã có).
 * Script không in password, pin, raw body.
 */

use Haidev6199\PaySwitch\Client\PaySwitchClient;
use Haidev6199\PaySwitch\Config\PaySwitchConfig;
use Haidev6199\PaySwitch\CommonStatus;
use Haidev6199\PaySwitch\ConfigType;
use Haidev6199\PaySwitch\Exceptions\BusinessException;
use Haidev6199\PaySwitch\Exceptions\HttpException;
use Haidev6199\PaySwitch\Exceptions\PaySwitchException;
use Haidev6199\PaySwitch\Exceptions\ValidationException;
use Haidev6199\PaySwitch\Response\ApiResponse;

$root = dirname(__DIR__);

if (!is_file($root . '/vendor/autoload.php')) {
    fwrite(STDERR, "Chưa có vendor. Chạy: composer install\n");
    exit(2);
}
require $root . '/vendor/autoload.php';
require $root . '/vendor/yiisoft/yii2/Yii.php';

// ---- Đọc .env (nếu có) ----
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

// ---- Tham số CLI ----
$options = getopt('', ['write', 'merchant-id:', 'acquirer:', 'help']);
if (isset($options['help'])) {
    echo "Usage: php examples/smoke_test.php [--write] [--merchant-id=N] [--acquirer=NAME]\n";
    exit(0);
}
$writeMode = isset($options['write']);
$merchantIdOpt = isset($options['merchant-id']) ? (int) $options['merchant-id'] : null;
$acquirerOpt = isset($options['acquirer']) ? (string) $options['acquirer'] : null;

// ---- Khởi tạo client ----
try {
    $config = PaySwitchConfig::fromEnv();
} catch (PaySwitchException $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
    fwrite(STDERR, "Ví dụ: PAYSWITCH_BASE_URL=https://pay-switch-uat.quikpay.vn php examples/smoke_test.php\n");
    exit(2);
}
$client = new PaySwitchClient($config);

echo "PaySwitch smoke test\n";
echo "Base URL : " . $config->getBaseUrl() . "\n";
echo "Mode     : " . ($writeMode ? 'READ + WRITE (chỉ dùng cho UAT!)' : 'READ ONLY') . "\n";
echo str_repeat('=', 70) . "\n";

// ---- Helper ----
$stats = ['PASS' => 0, 'FAIL' => 0, 'SKIP' => 0];

/**
 * @param callable(): ApiResponse $fn
 * @param string $expect 'success' | tên class exception mong đợi
 *
 * @return ApiResponse|null response khi thành công
 */
$run = function (string $name, callable $fn, string $expect = 'success') use (&$stats): ?ApiResponse {
    $start = microtime(true);
    $response = null;
    $got = 'success';
    $detail = '';

    try {
        $response = $fn();
        $detail = sprintf('http=%d', $response->http_status);
        $payload = is_array($response->data) ? ($response->data['data'] ?? null) : $response->data;
        if ($payload !== null) {
            $json = is_string($payload) ? $payload : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $detail .= ' data=' . (strlen($json) > 200 ? substr($json, 0, 200) . '...' : $json);
        }
    } catch (ValidationException $e) {
        $got = ValidationException::class;
        $detail = 'errors=' . json_encode($e->getErrors(), JSON_UNESCAPED_UNICODE);
    } catch (BusinessException $e) {
        $got = BusinessException::class;
        $detail = sprintf('http=%d code=%s message=%s', $e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        if ($e->getErrorDetails() !== []) {
            $detail .= ' details=' . json_encode($e->getErrorDetails(), JSON_UNESCAPED_UNICODE);
        }
    } catch (HttpException $e) {
        $got = HttpException::class;
        $detail = sprintf('http=%d message=%s', $e->getHttpStatus(), $e->getMessage());
    } catch (PaySwitchException $e) {
        $got = get_class($e);
        $detail = $e->getMessage();
    }

    $ms = (int) round((microtime(true) - $start) * 1000);
    $ok = $got === $expect;
    $stats[$ok ? 'PASS' : 'FAIL']++;

    $short = function (string $c): string {
        $pos = strrpos($c, '\\');
        return $pos === false ? $c : substr($c, $pos + 1);
    };

    printf("[%s] %-45s %5dms\n", $ok ? 'PASS' : 'FAIL', $name, $ms);
    printf("       expect=%s got=%s\n", $short($expect), $short($got));
    if ($detail !== '') {
        printf("       %s\n", $detail);
    }

    return $got === 'success' ? $response : null;
};

$skip = function (string $name, string $reason) use (&$stats): void {
    $stats['SKIP']++;
    printf("[SKIP] %-45s (%s)\n", $name, $reason);
};

// =====================================================================
// Nhóm 1: Health + endpoint đọc + validation (an toàn)
// =====================================================================
echo "\n--- Health ---\n";
$run('home()', function () use ($client) {
    return $client->home();
});
$run('healthCheck()', function () use ($client) {
    return $client->healthCheck();
});
// api-docs chỉ bật ở profile local/dev phía server: lỗi HTTP thì SKIP thay vì FAIL.
try {
    $docs = $client->apiDocs();
    $stats['PASS']++;
    printf("[PASS] %-45s http=%d\n", 'apiDocs()', $docs->http_status);
} catch (HttpException $e) {
    $skip('apiDocs()', 'server không bật api-docs, HTTP ' . $e->getHttpStatus());
} catch (PaySwitchException $e) {
    $stats['FAIL']++;
    printf("[FAIL] %-45s %s: %s\n", 'apiDocs()', get_class($e), $e->getMessage());
}

echo "\n--- Get không tồn tại (mong đợi BusinessException) ---\n";
$run('getMerchant(999999999)', function () use ($client) {
    return $client->getMerchant(['merchantId' => 999999999]);
}, BusinessException::class);
$run('getReader(SN_NOT_EXIST)', function () use ($client) {
    return $client->getReader(['serialNumber' => 'SN_NOT_EXIST']);
}, BusinessException::class);
$run('getSysTid(SYS_NOT_EXIST)', function () use ($client) {
    return $client->getSysTid(['sysTid' => 'SYS_NOT_EXIST']);
}, BusinessException::class);
$run('getAcquirerTid(TID_NOT_EXIST, ACQ_NOT_EXIST)', function () use ($client) {
    return $client->getAcquirerTid(['tid' => 'TID_NOT_EXIST', 'acquirer' => 'ACQ_NOT_EXIST']);
}, BusinessException::class);

echo "\n--- Validation (không gửi HTTP) ---\n";
$run('addSysTid PIN 5 số', function () use ($client) {
    return $client->addSysTid(['sysTid' => 'ST1', 'sysMid' => 'SM1', 'pin' => '12345', 'merchantId' => 42]);
}, ValidationException::class);
$run('resetConfigFlags serial + allReaders', function () use ($client) {
    return $client->resetConfigFlags(['serialNumber' => 'SN1', 'allReaders' => true]);
}, ValidationException::class);
$run('resetConfigFlags không serial, không all', function () use ($client) {
    return $client->resetConfigFlags(['allReaders' => false]);
}, ValidationException::class);

// =====================================================================
// Nhóm 2: Ghi dữ liệu (chỉ khi --write)
// =====================================================================
if ($writeMode) {
    echo "\n!!! WRITE MODE: sẽ tạo dữ liệu thật trên " . $config->getBaseUrl() . " !!!\n";

    $suffix = substr((string) time(), -8);

    echo "\n--- Merchant ---\n";
    $merchantId = $merchantIdOpt;
    if ($merchantId === null) {
        $res = $run('addMerchant(manual' . $suffix . ')', function () use ($client, $suffix) {
            return $client->addMerchant([
                'username' => 'manual' . $suffix,
                'password' => 'Passw0rd!',
                'merchantName' => 'Cua Hang Smoke Test',
                'shortName' => 'MT' . $suffix,
                'city' => 'Ho Chi Minh',
                'ward' => 'Phuong Ben Nghe',
                'address' => '123 Nguyen Hue',
                'email' => 'manual' . $suffix . '@example.com',
                'phone' => '09' . $suffix,
            ]);
        });
        if ($res !== null && isset($res->data['data']['id']) && is_numeric($res->data['data']['id'])) {
            $merchantId = (int) $res->data['data']['id'];
        }
    } else {
        $skip('addMerchant', 'dùng --merchant-id=' . $merchantId);
    }

    if ($merchantId !== null) {
        $run('getMerchant(' . $merchantId . ')', function () use ($client, $merchantId) {
            return $client->getMerchant(['merchantId' => $merchantId]);
        });
        $run('updateMerchant(' . $merchantId . ')', function () use ($client, $merchantId) {
            return $client->updateMerchant([
                'merchantId' => $merchantId,
                'merchantName' => 'Cua Hang Smoke Test - Updated',
                'city' => 'Ho Chi Minh',
                'ward' => 'Phuong Sai Gon',
                'address' => '456 Le Loi',
            ]);
        });
    } else {
        $skip('getMerchant / updateMerchant', 'không có merchantId');
    }

    echo "\n--- Acquirer ---\n";
    $acquirer = $acquirerOpt;
    if ($acquirer === null) {
        $name = 'ACQ' . $suffix;
        if ($run('addAcquirer(' . $name . ')', function () use ($client, $name) {
            return $client->addAcquirer(['name' => $name, 'description' => 'Ngan hang smoke test', 'status' => CommonStatus::ACTIVE]);
        }) !== null) {
            $acquirer = $name;
            $run('addAcquirer trùng tên ' . $name, function () use ($client, $name) {
                return $client->addAcquirer(['name' => $name, 'description' => 'Trung ten', 'status' => CommonStatus::ACTIVE]);
            }, BusinessException::class);
        }
    } else {
        $skip('addAcquirer', 'dùng --acquirer=' . $acquirer);
    }

    echo "\n--- Reader ---\n";
    if ($merchantId !== null) {
        $serial = 'SN' . $suffix;
        if ($run('addReader(' . $serial . ')', function () use ($client, $serial, $merchantId) {
            return $client->addReader(['serialNumber' => $serial, 'status' => CommonStatus::ACTIVE, 'readerType' => 'PAX_A920', 'merchantId' => $merchantId]);
        }) !== null) {
            $run('getReader(' . $serial . ')', function () use ($client, $serial) {
                return $client->getReader(['serialNumber' => $serial]);
            });
            $run('resetConfigFlags(' . $serial . ', EMV_CONFIG)', function () use ($client, $serial) {
                return $client->resetConfigFlags(['serialNumber' => $serial, 'configType' => ConfigType::EMV_CONFIG]);
            });
        } else {
            $skip('getReader / resetConfigFlags', 'addReader thất bại');
        }
    } else {
        $skip('addReader / getReader / resetConfigFlags', 'không có merchantId');
    }

    echo "\n--- MID / TID ---\n";
    if ($merchantId !== null) {
        $sysTid = 'ST' . substr($suffix, -6);                     // đúng 8 ký tự
        if ($run('addSysTid(' . $sysTid . ')', function () use ($client, $sysTid, $suffix, $merchantId) {
            return $client->addSysTid([
                'sysTid' => $sysTid,
                'sysMid' => 'SM' . str_pad($suffix, 13, '0', STR_PAD_LEFT), // đúng 15 ký tự
                'pin' => '123456',
                'merchantId' => $merchantId,
                'address' => '123 Nguyen Hue, Ho Chi Minh',
            ]);
        }) !== null) {
            $run('getSysTid(' . $sysTid . ')', function () use ($client, $sysTid) {
                return $client->getSysTid(['sysTid' => $sysTid]);
            });

            if ($acquirer !== null) {
                $tid = 'T' . $suffix;
                if ($run('addAcquirerTid(' . $tid . ', ' . $acquirer . ')', function () use ($client, $sysTid, $tid, $suffix, $acquirer) {
                    return $client->addAcquirerTid([
                        'sysTid' => $sysTid,
                        'tid' => $tid,
                        'mid' => 'M' . $suffix,
                        'acquirer' => $acquirer,
                        'status' => CommonStatus::ACTIVE,
                        'currency' => 'VND',
                    ]);
                }) !== null) {
                    $run('getAcquirerTid(' . $tid . ', ' . $acquirer . ')', function () use ($client, $tid, $acquirer) {
                        return $client->getAcquirerTid(['tid' => $tid, 'acquirer' => $acquirer]);
                    });
                } else {
                    $skip('getAcquirerTid', 'addAcquirerTid thất bại');
                }
            } else {
                $skip('addAcquirerTid / getAcquirerTid', 'không có acquirer');
            }

            $run('changeSysTidPin(' . $sysTid . ')', function () use ($client, $sysTid) {
                return $client->changeSysTidPin(['sysTid' => $sysTid, 'newPin' => '654321']);
            });
            $run('updateSysTidStatus(' . $sysTid . ', SUSPENDED)', function () use ($client, $sysTid) {
                return $client->updateSysTidStatus(['sysTid' => $sysTid, 'status' => CommonStatus::SUSPENDED]);
            });
        } else {
            $skip('getSysTid / acquirerTid / changePin / updateStatus', 'addSysTid thất bại');
        }
    } else {
        $skip('MID/TID', 'không có merchantId');
    }
} else {
    echo "\n(Bỏ qua nhóm ghi dữ liệu. Thêm --write để chạy trên UAT.)\n";
}

// ---- Tổng kết ----
echo "\n" . str_repeat('=', 70) . "\n";
printf("PASS: %d  FAIL: %d  SKIP: %d\n", $stats['PASS'], $stats['FAIL'], $stats['SKIP']);

exit($stats['FAIL'] > 0 ? 1 : 0);
