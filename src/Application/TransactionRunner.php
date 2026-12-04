<?php

declare(strict_types=1);

namespace Application;

interface TransactionRunner
{
    /**
     * Wykonuje $operation w jednej transakcji: albo zapisze się wszystko, albo nic.
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function transactional(callable $operation): mixed;
}
