<?php

interface TaskInterface {
    public function getName(): string;
    public function isDue(DateTime $now): bool;
    public function run(): bool;
    public function shouldRetry(): bool;
    public function getRetryInterval(): int;
}
