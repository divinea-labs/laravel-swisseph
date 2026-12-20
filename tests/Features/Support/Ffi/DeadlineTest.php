<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Exceptions\CalculationTimedOutException;
use DivineaLabs\Swisseph\Support\Ffi\Deadline;

it('expires after its time', function () {
    $deadline = Deadline::after(0.01);
    usleep(20_000);

    expect(fn () => $deadline->check())->toThrow(CalculationTimedOutException::class);
});

it('does not count the time while paused', function () {
    $deadline = Deadline::after(0.05);
    $deadline->pause();
    usleep(100_000);
    $deadline->resume();

    $deadline->check();
    expect(true)->toBeTrue();
});

it('counts the time again after resuming', function () {
    $deadline = Deadline::after(0.05);
    $deadline->pause();
    usleep(60_000);
    $deadline->resume();
    usleep(60_000);

    expect(fn () => $deadline->check())->toThrow(CalculationTimedOutException::class);
});
