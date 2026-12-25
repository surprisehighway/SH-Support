<?php

namespace SurpriseHighway\Support;

use Throwable;
use WP_REST_Request;
use WP_REST_Response;

if (!defined('ABSPATH')) {
    exit;
}

class Rest
{
    public const NAMESPACE = 'surprise-highway-support/v1';

    public static function register(): void
    {
        register_rest_route(self::NAMESPACE, '/report', [
            'methods' => 'GET',
            'callback' => [self::class, 'handle'],
            // Token checks live in handle() so errors keep the {"error":"..."} shape.
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::NAMESPACE, '/report/files', [
            'methods' => 'GET',
            'callback' => [self::class, 'handle_files'],
            'permission_callback' => '__return_true',
        ]);
    }

    public static function handle(WP_REST_Request $request): WP_REST_Response
    {
        return self::answer($request, [Report::class, 'build']);
    }

    public static function handle_files(WP_REST_Request $request): WP_REST_Response
    {
        return self::answer($request, [Report::class, 'files']);
    }

    private static function answer(WP_REST_Request $request, callable $build): WP_REST_Response
    {
        $token = Report::token();

        if ($token === null) {
            return self::respond(['error' => 'notFound'], 404);
        }

        $supplied = self::supplied_token($request);

        if ($supplied === null || !hash_equals($token, $supplied)) {
            return self::respond(['error' => 'unauthorized'], 401);
        }

        try {
            return self::respond($build(), 200);
        } catch (Throwable $e) {
            error_log('Surprise Highway Support: ' . $e->getMessage());
            return self::respond(['error' => 'reportFailed'], 500);
        }
    }

    private static function supplied_token(WP_REST_Request $request): ?string
    {
        $authorization = $request->get_header('authorization');

        if (is_string($authorization) && preg_match('/^Bearer\s+(.+)$/i', trim($authorization), $matches)) {
            return trim($matches[1]);
        }

        $fallback = $request->get_header('x_sh_support_token');

        return is_string($fallback) && trim($fallback) !== '' ? trim($fallback) : null;
    }

    private static function respond(array $data, int $status): WP_REST_Response
    {
        $response = new WP_REST_Response($data, $status);
        $response->header('Cache-Control', 'no-store');
        return $response;
    }
}
