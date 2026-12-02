<?php

namespace app\controllers;

use Haidev6199\PaySwitch\Exceptions\BusinessException;
use Haidev6199\PaySwitch\Exceptions\ConnectionException;
use Haidev6199\PaySwitch\Exceptions\PaySwitchException;
use Haidev6199\PaySwitch\Exceptions\TimeoutException;
use Haidev6199\PaySwitch\Exceptions\ValidationException;
use Haidev6199\PaySwitch\Response\ApiResponse;
use Yii;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\Response;

/**
 * Ví dụ controller Yii2 bọc toàn bộ API PaySwitch.
 *
 * Body JSON của request được truyền thẳng vào client dưới dạng mảng; package tự validate
 * (field bắt buộc, định dạng, key lạ) trước khi gửi lên PaySwitch.
 *
 *   curl -X POST https://app.local/pay-switch/update-merchant \
 *        -H 'Content-Type: application/json' \
 *        -d '{"merchantId": 42, "merchantName": "Cua Hang ABC", "address": "456 Le Loi"}'
 *
 * Route mặc định của Yii: POST /pay-switch/<tên-api> → action<TenApi>.
 * Cần bật JsonParser cho request (xem examples/config/web.php).
 */
class PaySwitchController extends Controller
{
    /**
     * API JSON gọi từ client/service khác, không dùng form nên tắt CSRF.
     * Trong thực tế nên bảo vệ bằng xác thực (token, IP whitelist...) qua behaviors().
     */
    public $enableCsrfValidation = false;

    public function behaviors(): array
    {
        return [
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'health' => ['GET'],
                    '*' => ['POST'],
                ],
            ],
        ];
    }

    // ---- Health ----

    public function actionHealth(): Response
    {
        return $this->respond(function () {
            return Yii::$app->payswitch->healthCheck();
        });
    }

    // ---- Merchant ----

    /** Body: username*, password*, merchantName*, shortName*, city*, ward*, address*, email, phone */
    public function actionAddMerchant(): Response
    {
        return $this->respond(function () {
            return Yii::$app->payswitch->addMerchant($this->body());
        });
    }

    /** Body: merchantId* */
    public function actionGetMerchant(): Response
    {
        return $this->respond(function () {
            return Yii::$app->payswitch->getMerchant($this->body());
        });
    }

    /** Body: merchantId*, merchantName*, email, phone, city, ward, address */
    public function actionUpdateMerchant(): Response
    {
        return $this->respond(function () {
            return Yii::$app->payswitch->updateMerchant($this->body());
        });
    }

    /** Body: name*, description, status (ACTIVE|PENDING|SUSPENDED) */
    public function actionAddAcquirer(): Response
    {
        return $this->respond(function () {
            return Yii::$app->payswitch->addAcquirer($this->body());
        });
    }

    /** Body: name* */
    public function actionGetAcquirer(): Response
    {
        return $this->respond(function () {
            return Yii::$app->payswitch->getAcquirer($this->body());
        });
    }

    // ---- Reader ----

    /** Body: serialNumber*, status*, readerType*, merchantId* */
    public function actionAddReader(): Response
    {
        return $this->respond(function () {
            return Yii::$app->payswitch->addReader($this->body());
        });
    }

    /** Body: serialNumber* */
    public function actionGetReader(): Response
    {
        return $this->respond(function () {
            return Yii::$app->payswitch->getReader($this->body());
        });
    }

    /** Body: serialNumber HOẶC allReaders=true, configType (EMV_CONFIG|CAPK) */
    public function actionResetConfigFlags(): Response
    {
        return $this->respond(function () {
            return Yii::$app->payswitch->resetConfigFlags($this->body());
        });
    }

    // ---- MID / TID ----

    /** Body: sysTid*, sysMid*, pin*, merchantId*, address, acquirerTid, acquirerMid, acquirer, currency */
    public function actionAddSysTid(): Response
    {
        return $this->respond(function () {
            return Yii::$app->payswitch->addSysTid($this->body());
        });
    }

    /** Body: sysTid*, tid*, mid*, acquirer*, status*, currency */
    public function actionAddAcquirerTid(): Response
    {
        return $this->respond(function () {
            return Yii::$app->payswitch->addAcquirerTid($this->body());
        });
    }

    /** Body: tid*, acquirer* */
    public function actionGetAcquirerTid(): Response
    {
        return $this->respond(function () {
            return Yii::$app->payswitch->getAcquirerTid($this->body());
        });
    }

    /** Body: sysTid* */
    public function actionGetSysTid(): Response
    {
        return $this->respond(function () {
            return Yii::$app->payswitch->getSysTid($this->body());
        });
    }

    /** Body: sysTid*, newPin* */
    public function actionChangeSysTidPin(): Response
    {
        return $this->respond(function () {
            return Yii::$app->payswitch->changeSysTidPin($this->body());
        });
    }

    /** Body: sysTid*, status* (ACTIVE|PENDING|SUSPENDED) */
    public function actionUpdateSysTidStatus(): Response
    {
        return $this->respond(function () {
            return Yii::$app->payswitch->updateSysTidStatus($this->body());
        });
    }

    // ---- Helpers ----

    /**
     * @return array<string, mixed>
     */
    private function body(): array
    {
        $params = Yii::$app->request->getBodyParams();

        return is_array($params) ? $params : [];
    }

    /**
     * Gọi PaySwitch và chuyển kết quả/exception thành JSON response.
     * Không trả về hoặc ghi log raw body, password, pin.
     *
     * @param callable(): ApiResponse $call
     */
    private function respond(callable $call): Response
    {
        try {
            $response = $call();

            return $this->asJson(['success' => true, 'data' => $response->data]);
        } catch (ValidationException $e) {
            return $this->asJson(['success' => false, 'errors' => $e->getErrors()])->setStatusCode(422);
        } catch (BusinessException $e) {
            return $this->asJson([
                'success' => false,
                'error_code' => $e->getErrorCode(),
                'message' => $e->getMessage(),
            ])->setStatusCode(422);
        } catch (TimeoutException | ConnectionException $e) {
            // Endpoint add-*/update-*/change-* không tự retry. Trước khi gửi lại cần kiểm tra
            // trên PaySwitch xem bản ghi đã được tạo/cập nhật chưa.
            Yii::error('PaySwitch không phản hồi: ' . get_class($e), 'payswitch');

            return $this->asJson(['success' => false, 'message' => 'Hệ thống thanh toán tạm thời không khả dụng.'])
                ->setStatusCode(503);
        } catch (PaySwitchException $e) {
            Yii::error('Lỗi PaySwitch: ' . get_class($e), 'payswitch');

            return $this->asJson(['success' => false, 'message' => 'Lỗi khi gọi PaySwitch.'])->setStatusCode(502);
        }
    }
}
