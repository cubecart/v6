<?php
/**
 * CubeCart v6
 * ========================================
 * CubeCart is a registered trade mark of CubeCart Limited
 * Copyright CubeCart Limited 2026. All rights reserved.
 * UK Private Limited Company No. 5323904
 * ========================================
 * Web:   https://www.cubecart.com
 * Email:  hello@cubecart.com
 * License:  GPL-3.0 https://www.gnu.org/licenses/quick-guide-gplv3.html
 */

/**
 * API Response handler - standardized JSON envelope
 */
class ApiResponse
{
    /**
     * Send a success response
     */
    public static function success($data = null, $meta = array(), $httpStatus = 200)
    {
        $response = array('success' => true);
        if ($data !== null) {
            $response['data'] = $data;
        }
        if (!empty($meta)) {
            $response['meta'] = $meta;
        }
        self::_send($response, $httpStatus);
    }

    /**
     * Send a paginated success response
     */
    public static function paginated($data, $page, $perPage, $total)
    {
        $totalPages = ($perPage > 0) ? (int)ceil($total / $perPage) : 1;
        $meta = array(
            'page'        => (int)$page,
            'per_page'    => (int)$perPage,
            'total'       => (int)$total,
            'total_pages' => $totalPages,
        );
        self::success($data, $meta);
    }

    /**
     * Send an error response
     */
    public static function error($message, $code = 'ERROR', $httpStatus = 400)
    {
        $response = array(
            'success' => false,
            'error'   => array(
                'code'    => $code,
                'message' => $message,
                'status'  => $httpStatus,
            ),
        );
        self::_send($response, $httpStatus);
    }

    /**
     * Encode and send a response, then stop
     *
     * json_encode() returns false for data it cannot encode, such as a binary
     * column or a string that is not valid UTF-8. Echoing that sent an empty
     * body with a 200 status, so it is reported as an error instead (#4773).
     */
    private static function _send(array $response, $httpStatus)
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $json  = json_encode($response, $flags);
        if ($json === false) {
            // Straight to the store's error log: the API replaces the usual error handler
            $reason = 'API response could not be encoded: '.json_last_error_msg();
            if (isset($GLOBALS['debug']) && is_object($GLOBALS['debug'])) {
                $GLOBALS['debug']->errorLogger(E_USER_ERROR, $reason, __FILE__, __LINE__);
            } else {
                error_log($reason);
            }
            $httpStatus = 500;
            $json = json_encode(array(
                'success' => false,
                'error'   => array(
                    'code'    => 'ENCODE_ERROR',
                    'message' => 'The response could not be encoded',
                    'status'  => $httpStatus,
                ),
            ), $flags);
        }
        http_response_code($httpStatus);
        echo $json;
        exit;
    }

    /**
     * Send 201 Created response
     */
    public static function created($data)
    {
        self::success($data, array(), 201);
    }

    /**
     * Send 204 No Content response
     */
    public static function noContent()
    {
        http_response_code(204);
        exit;
    }
}
