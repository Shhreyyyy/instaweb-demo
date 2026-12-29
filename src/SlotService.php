<?php

declare(strict_types=1);

final class SlotService
{
    private readonly DateTimeZone $tz;

    public function __construct(
        private readonly string $timezone,
        private readonly int $openHour,
        private readonly int $closeHour,
        private readonly int $slotMinutes,
        private readonly int $daysAhead
    ) {
        $this->tz = new DateTimeZone($this->timezone);
    }

    public function timezone(): DateTimeZone
    {
        return $this->tz;
    }

    public function buildAvailability(BookingRepository $repository, ?DateTimeImmutable $now = null): array
    {
        $now = ($now ?? new DateTimeImmutable('now', $this->tz))->setTimezone($this->tz);
        $today = $now->setTime(0, 0);
        $lastDay = $today->modify('+' . ($this->daysAhead - 1) . ' days')->setTime(23, 59, 59);

        $bookedMap = $repository->getConfirmedSlotMap(
            $today->format('Y-m-d H:i:s'),
            $lastDay->format('Y-m-d H:i:s')
        );

        $days = [];
        for ($dayOffset = 0; $dayOffset < $this->daysAhead; $dayOffset++) {
            $dayStart = $today->modify('+' . $dayOffset . ' days');
            $cursor = $dayStart->setTime($this->openHour, 0);
            $dayClose = $dayStart->setTime($this->closeHour, 0);

            $slots = [];
            while ($cursor < $dayClose) {
                $slotEnd = $cursor->modify('+' . $this->slotMinutes . ' minutes');
                if ($slotEnd > $dayClose) {
                    break;
                }

                $startKey = $cursor->format('Y-m-d H:i:s');
                $isFuture = $cursor > $now;
                $isBooked = isset($bookedMap[$startKey]);

                if ($isFuture && !$isBooked) {
                    $slots[] = [
                        'start' => $startKey,
                        'end' => $slotEnd->format('Y-m-d H:i:s'),
                        'label' => $cursor->format('g:i A'),
                        'time_range' => $cursor->format('g:i A') . ' – ' . $slotEnd->format('g:i A'),
                    ];
                }

                $cursor = $slotEnd;
            }

            $dayLabel = match ($dayOffset) {
                0 => 'Today',
                1 => 'Tomorrow',
                default => $dayStart->format('D'),
            };

            $days[] = [
                'date' => $dayStart->format('Y-m-d'),
                'day_label' => $dayLabel,
                'date_label' => $dayStart->format('M j'),
                'is_today' => $dayOffset === 0,
                'free_count' => count($slots),
                'slots' => $slots,
            ];
        }

        return [
            'timezone' => $this->timezone,
            'days' => $days,
        ];
    }

    public function validateRequestedSlot(string $rawStart, ?DateTimeImmutable $now = null): ?array
    {
        $rawStart = trim($rawStart);
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $rawStart, $this->tz);
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $dt === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $dt->format('Y-m-d H:i:s') !== $rawStart
        ) {
            return null;
        }

        $now = ($now ?? new DateTimeImmutable('now', $this->tz))->setTimezone($this->tz);
        if ($dt <= $now) {
            return null;
        }

        $today = $now->setTime(0, 0);
        $maxDay = $today->modify('+' . ($this->daysAhead - 1) . ' days');
        $slotDay = $dt->setTime(0, 0);
        if ($slotDay < $today || $slotDay > $maxDay) {
            return null;
        }

        $open = $slotDay->setTime($this->openHour, 0);
        $close = $slotDay->setTime($this->closeHour, 0);
        $slotEnd = $dt->modify('+' . $this->slotMinutes . ' minutes');
        if ($dt < $open || $slotEnd > $close) {
            return null;
        }

        $minutesSinceOpen = intdiv($dt->getTimestamp() - $open->getTimestamp(), 60);
        if ($minutesSinceOpen < 0 || ($minutesSinceOpen % $this->slotMinutes) !== 0) {
            return null;
        }

        return [
            'start' => $dt->format('Y-m-d H:i:s'),
            'end' => $slotEnd->format('Y-m-d H:i:s'),
        ];
    }
}
