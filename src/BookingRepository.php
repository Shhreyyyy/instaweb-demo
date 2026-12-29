<?php

declare(strict_types=1);

final class SlotAlreadyBookedException extends RuntimeException
{
}

final class BookingRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function getConfirmedSlotMap(string $fromDateTime, string $toDateTime): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT slot_start
               FROM bookings
              WHERE status = 'confirmed'
                AND slot_start >= :from_dt
                AND slot_start <= :to_dt"
        );
        $stmt->execute([
            ':from_dt' => $fromDateTime,
            ':to_dt' => $toDateTime,
        ]);

        $booked = [];
        foreach ($stmt->fetchAll() as $row) {
            $booked[(string) $row['slot_start']] = true;
        }

        return $booked;
    }

    public function createBooking(
        string $slotStart,
        string $slotEnd,
        string $customerName,
        string $customerPhone
    ): array {
        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare(
                "INSERT INTO bookings (slot_start, slot_end, customer_name, customer_phone, status)
                 VALUES (:slot_start, :slot_end, :customer_name, :customer_phone, 'confirmed')"
            );
            $stmt->execute([
                ':slot_start' => $slotStart,
                ':slot_end' => $slotEnd,
                ':customer_name' => $customerName,
                ':customer_phone' => $customerPhone,
            ]);

            $id = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();

            return [
                'id' => $id,
                'slot_start' => $slotStart,
                'slot_end' => $slotEnd,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'status' => 'confirmed',
            ];
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            $driverCode = (int) ($e->errorInfo[1] ?? 0);
            if ($e->getCode() === '23000' && $driverCode === 1062) {
                throw new SlotAlreadyBookedException(
                    'Sorry, that slot was just booked by someone else. Please pick another time.',
                    0,
                    $e
                );
            }

            throw $e;
        }
    }

    public function listBookings(?string $statusFilter = null): array
    {
        if ($statusFilter === 'confirmed' || $statusFilter === 'cancelled') {
            $stmt = $this->pdo->prepare(
                "SELECT id, slot_start, slot_end, customer_name, customer_phone, status, created_at, cancelled_at
                   FROM bookings
                  WHERE status = :status
                  ORDER BY slot_start ASC, id DESC"
            );
            $stmt->execute([':status' => $statusFilter]);
        } else {
            $stmt = $this->pdo->query(
                "SELECT id, slot_start, slot_end, customer_name, customer_phone, status, created_at, cancelled_at
                   FROM bookings
                  ORDER BY (status = 'confirmed') DESC, slot_start ASC, id DESC"
            );
        }

        return $stmt->fetchAll();
    }

    public function getCounts(string $nowDateTime): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_count,
                SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) AS confirmed_count,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count,
                SUM(CASE WHEN status = 'confirmed' AND slot_start >= :now_dt THEN 1 ELSE 0 END) AS upcoming_count
             FROM bookings"
        );
        $stmt->execute([':now_dt' => $nowDateTime]);
        $row = $stmt->fetch() ?: [];

        return [
            'all' => (int) ($row['total_count'] ?? 0),
            'confirmed' => (int) ($row['confirmed_count'] ?? 0),
            'cancelled' => (int) ($row['cancelled_count'] ?? 0),
            'upcoming' => (int) ($row['upcoming_count'] ?? 0),
        ];
    }

    public function cancelBooking(int $bookingId): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE bookings
                SET status = 'cancelled',
                    cancelled_at = CURRENT_TIMESTAMP
              WHERE id = :id
                AND status = 'confirmed'"
        );
        $stmt->execute([':id' => $bookingId]);

        return $stmt->rowCount() > 0;
    }
}
