<?php

namespace App\Domain\Settings\Mail;

use Closure;

/**
 * Whose mail settings the e-mail being sent uses: the tenant named by run() — for code with no tenant bound, like the
 * password reset link — otherwise the bound one, otherwise nobody's (the server's .env settings).
 */
class MailTenant
{
    /** @var list<int> */
    private array $stack = [];

    public function currentId(): ?int
    {
        if ($this->stack !== []) {
            return $this->stack[count($this->stack) - 1];
        }

        return app()->bound('tenant') ? (int) app('tenant')->id : null;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(int $tenantId, Closure $callback): mixed
    {
        $this->stack[] = $tenantId;

        try {
            return $callback();
        } finally {
            array_pop($this->stack);
        }
    }
}
