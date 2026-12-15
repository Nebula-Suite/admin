<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product\SaveGuard;

use Magento\Framework\App\Request\Http;
use PHPUnit\Framework\TestCase;

/**
 * An Http request stub whose getPost/getParam/setPostValue read and write one array, so a test can see what a
 * preserver put back.
 */
trait PostBackedRequest
{
    /** @var array<string, mixed> */
    private array $post = [];

    /**
     * @param array<string, mixed> $post
     * @return \Magento\Framework\App\Request\Http
     */
    private function request(array $post): Http
    {
        /** @var TestCase $this */
        $this->post = $post;
        $request = $this->createStub(Http::class);
        $request->method('getPost')->willReturnCallback(
            fn (?string $name = null, mixed $default = null) => $name === null
                ? $this->post
                : ($this->post[$name] ?? $default)
        );
        $request->method('getParam')->willReturnCallback(
            fn (string $name, mixed $default = null) => $this->post[$name] ?? $default
        );
        $request->method('setPostValue')->willReturnCallback(
            function (string|array $name, mixed $value = null) use ($request): Http {
                if (is_array($name)) {
                    $this->post = $name;
                } else {
                    $this->post[$name] = $value;
                }

                return $request;
            }
        );

        return $request;
    }
}
