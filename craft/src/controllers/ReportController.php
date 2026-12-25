<?php

namespace surprisehighway\support\controllers;

use Craft;
use craft\web\Controller;
use surprisehighway\support\Plugin;
use surprisehighway\support\services\ReportService;
use Throwable;
use yii\web\Response;

class ReportController extends Controller
{
    protected array|bool|int $allowAnonymous = [
        'index' => self::ALLOW_ANONYMOUS_LIVE | self::ALLOW_ANONYMOUS_OFFLINE,
        'files' => self::ALLOW_ANONYMOUS_LIVE | self::ALLOW_ANONYMOUS_OFFLINE,
    ];

    /**
     * CSRF only applies to non-GET requests, which are rejected with a 405 below.
     */
    public $enableCsrfValidation = false;

    public function actionIndex(): Response
    {
        return $this->answer(fn(ReportService $service) => $service->build());
    }

    public function actionFiles(): Response
    {
        return $this->answer(fn(ReportService $service) => $service->files());
    }

    /**
     * @param callable(ReportService): array $build
     */
    private function answer(callable $build): Response
    {
        $this->response->getHeaders()->set('Cache-Control', 'no-store');

        if (!$this->request->getIsGet()) {
            return $this->error(405, 'methodNotAllowed');
        }

        $service = Plugin::getInstance()->getReport();
        $token = $service->getToken();

        if ($token === null) {
            return $this->error(404, 'notFound');
        }

        $supplied = $this->suppliedToken();

        if ($supplied === null || !hash_equals($token, $supplied)) {
            return $this->error(401, 'unauthorized');
        }

        try {
            $report = $build($service);
        } catch (Throwable $e) {
            Craft::error($e, __METHOD__);
            return $this->error(500, 'reportFailed');
        }

        return $this->asJson($report);
    }

    private function suppliedToken(): ?string
    {
        $headers = $this->request->getHeaders();
        $authorization = $headers->get('Authorization')
            ?? $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? null;

        if (is_string($authorization) && preg_match('/^Bearer\s+(.+)$/i', trim($authorization), $matches)) {
            return trim($matches[1]);
        }

        $fallback = $headers->get('X-SH-Support-Token');

        return is_string($fallback) && trim($fallback) !== '' ? trim($fallback) : null;
    }

    private function error(int $status, string $code): Response
    {
        $this->response->setStatusCode($status);
        return $this->asJson(['error' => $code]);
    }
}
