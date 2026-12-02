<?php

namespace Haidev6199\PaySwitch;

use Haidev6199\PaySwitch\Exceptions\ValidationException;

/**
 * Kiểm tra mảng tham số theo khai báo trong Endpoints và dựng payload gửi lên PaySwitch.
 *
 * - Key không khai báo cho endpoint bị từ chối.
 * - Field null hoặc chuỗi rỗng không được gửi.
 * - Rule `id`: nhận int hoặc chuỗi số dương, gửi dạng int.
 * - Rule `bool`: chỉ nhận true/false; false không được gửi.
 * - Field còn lại gửi dạng chuỗi.
 *
 * Thông báo lỗi không chứa giá trị đầu vào (tránh lộ password/pin).
 */
final class Validator
{
    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed> payload
     *
     * @throws ValidationException
     */
    public static function payload(string $endpoint, array $params): array
    {
        $fields = Endpoints::get($endpoint)['fields'];
        $errors = [];

        foreach (array_keys($params) as $key) {
            if (!array_key_exists($key, $fields)) {
                $errors[] = sprintf('%s không phải field hợp lệ của %s.', $key, $endpoint);
            }
        }

        $payload = [];
        foreach ($fields as $name => $rules) {
            $value = $params[$name] ?? null;

            if (self::isBlank($value)) {
                if (in_array('required', $rules, true)) {
                    $errors[] = $name . ' là bắt buộc.';
                }
                continue;
            }

            $error = self::check($name, $value, $rules, $normalized);
            if ($error !== null) {
                $errors[] = $error;
                continue;
            }
            if ($normalized !== false) {
                $payload[$name] = $normalized;
            }
        }

        if ($errors === []) {
            $errors = self::crossRules($endpoint, $payload);
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $payload;
    }

    /**
     * @param mixed    $value
     * @param string[] $rules
     * @param mixed    $normalized giá trị đưa vào payload
     */
    private static function check(string $name, $value, array $rules, &$normalized): ?string
    {
        if (in_array('bool', $rules, true)) {
            if (!is_bool($value)) {
                return $name . ' phải là true hoặc false.';
            }
            $normalized = $value;

            return null;
        }

        if (!is_scalar($value) || is_bool($value)) {
            return $name . ' phải là chuỗi hoặc số.';
        }

        if (in_array('id', $rules, true)) {
            if (!(is_int($value) || (is_string($value) && ctype_digit($value))) || (int) $value <= 0) {
                return $name . ' phải là số dương.';
            }
            $normalized = (int) $value;

            return null;
        }

        $value = (string) $value;
        $normalized = $value;

        foreach ($rules as $rule) {
            switch ($rule) {
                case 'email':
                    if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                        return $name . ' không đúng định dạng.';
                    }
                    break;
                case 'phone':
                    if (!self::isDigits($value, 10, 10)) {
                        return $name . ' phải gồm đúng 10 chữ số.';
                    }
                    break;
                case 'pin':
                    if (!self::isDigits($value, 6, 8)) {
                        return $name . ' phải gồm 6 đến 8 chữ số.';
                    }
                    break;
                case 'status':
                    if (!CommonStatus::isValid($value)) {
                        return $name . ' phải là ' . implode(' hoặc ', CommonStatus::values()) . '.';
                    }
                    break;
                case 'configType':
                    if (!ConfigType::isValid($value)) {
                        return $name . ' phải là ' . implode(' hoặc ', ConfigType::values()) . ' (hoặc để trống).';
                    }
                    break;
                case 'currency':
                    if (!preg_match('/^[A-Z]{3}$/', $value)) {
                        return $name . ' phải theo định dạng ISO 4217 3 ký tự, ví dụ VND.';
                    }
                    break;
                default:
                    if (strpos($rule, 'max:') === 0 && self::strlen($value) > (int) substr($rule, 4)) {
                        return $name . ' tối đa ' . substr($rule, 4) . ' ký tự.';
                    }
                    if (strpos($rule, 'len:') === 0 && self::strlen($value) !== (int) substr($rule, 4)) {
                        return $name . ' phải dài đúng ' . substr($rule, 4) . ' ký tự.';
                    }
            }
        }

        return null;
    }

    /**
     * Rule liên quan nhiều field.
     *
     * @param array<string, mixed> $payload
     *
     * @return string[]
     */
    private static function crossRules(string $endpoint, array $payload): array
    {
        if ($endpoint === 'resetConfigFlags') {
            $hasSerial = isset($payload['serialNumber']);
            $all = ($payload['allReaders'] ?? false) === true;
            if ($hasSerial && $all) {
                return ['Không được truyền đồng thời serialNumber và allReaders=true.'];
            }
            if (!$hasSerial && !$all) {
                return ['Phải truyền serialNumber hoặc allReaders=true.'];
            }
        }

        if ($endpoint === 'addSysTid' && isset($payload['acquirerTid']) && !isset($payload['acquirer'])) {
            return ['acquirer là bắt buộc khi có acquirerTid.'];
        }

        return [];
    }

    /**
     * @param mixed $value
     */
    private static function isBlank($value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    private static function isDigits(string $value, int $min, int $max): bool
    {
        return preg_match('/^\d{' . $min . ',' . $max . '}$/', $value) === 1;
    }

    private static function strlen(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }
}
