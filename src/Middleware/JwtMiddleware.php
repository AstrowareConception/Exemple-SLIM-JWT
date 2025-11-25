<?php
declare(strict_types=1);

namespace App\Middleware;

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as Handler;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class JwtMiddleware implements MiddlewareInterface
{
    private array $settings;

    public function __construct(array $settings)
    {
        $this->settings = $settings;
    }

    public function process(Request $request, Handler $handler): Response
    {
        $auth = $request->getHeaderLine('Authorization');
        if (!preg_match('/^Bearer\s+(.*)$/i', $auth, $m)) {
            $this->debugLog('[JWT] Authorization header missing or not in "Bearer <token>" format. Raw header: ' . ($auth !== '' ? '[present but invalid]' : '[empty]'));
            return $this->unauthorized();
        }
        $token = $m[1];
        try {
            $decoded = JWT::decode($token, new Key($this->settings['jwt']['secret'], 'HS256'));
            // Basic claims check (iss, exp handled by library)
            if (!empty($this->settings['jwt']['issuer']) && (($decoded->iss ?? null) !== $this->settings['jwt']['issuer'])) {
                $this->debugLog('[JWT] Issuer mismatch. Expected: ' . ($this->settings['jwt']['issuer'] ?? '') . ' Got: ' . (($decoded->iss ?? 'null')));
                return $this->unauthorized();
            }
            // Attach user id and role to request attributes
            $request = $request->withAttribute('user_id', (int)($decoded->sub ?? 0));
            $request = $request->withAttribute('is_admin', (bool)($decoded->is_admin ?? false));
        } catch (\Throwable $e) {
            $this->debugLog('[JWT] Decode error: ' . $e->getMessage());
            return $this->unauthorized();
        }

        return $handler->handle($request);
    }

    private function unauthorized(): Response
    {
        $response = new \Slim\Psr7\Response(401);
        $response->getBody()->write(json_encode(['error' => 'Unauthorized']));
        return $response->withHeader('Content-Type', 'application/json');
    }

    private function debugLog(string $message): void
    {
        try {
            $debug = (bool)($this->settings['debug'] ?? false);
            if ($debug) {
                error_log($message);
            }
        } catch (\Throwable $e) {
            // ignore logging errors
        }
    }
}
