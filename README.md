# Book Now, Salon Booking

A small PHP 8.3 and MySQL 8.0 salon booking page where visitors can book 30-minute salon slots for the next 7 days.

## What it does

- Lists free 30-minute slots from 9:00 AM to 6:00 PM for the next 7 days (past and already-booked slots are hidden).
- Lets a visitor pick a slot and book it with their name and phone number.
- Stops two people from getting the same slot even if they press **Book** at the same moment.
- Includes a simple admin page (`/admin.php`) to view bookings (filter by All / Confirmed / Cancelled) and cancel one. Cancelling frees the slot again without deleting the row.

## How to run

### With Docker Compose

```bash
docker compose up --build
```

Open:
- Booking page: http://localhost:8080
- Admin page: http://localhost:8080/admin.php
  - Username: `shrey`
  - Password: `shrey`

`database/schema.sql` and `database/seed.sql` run automatically the first time MySQL starts. To reset the database:

```bash
docker compose down -v
docker compose up --build
```

### Without Docker (local PHP + MySQL)

1. Create the database and load the SQL files:
   ```bash
   mysql -u root -p -e "CREATE DATABASE salon_booking CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   mysql -u root -p salon_booking < database/schema.sql
   mysql -u root -p salon_booking < database/seed.sql
   ```
2. Copy `.env.example` to `.env` and fill in your local MySQL username/password.
3. Run the app:
   ```bash
   php -S localhost:8080 -t public
   ```

## How double booking is prevented

If you check `SELECT COUNT(*)` first and then run `INSERT`, two requests arriving at the same time can both see `0` and both insert.

A plain `UNIQUE(slot_start)` also breaks cancelling, because once a row is cancelled nobody can book that time again unless you delete the row.

To handle both, `database/schema.sql` uses a stored generated column with a `UNIQUE` index:

```sql
active_slot_start DATETIME GENERATED ALWAYS AS (
    CASE WHEN status = 'confirmed' THEN slot_start ELSE NULL END
) STORED,
UNIQUE KEY uq_bookings_active_slot (active_slot_start)
```

- Confirmed bookings store `slot_start` in `active_slot_start`.
- Cancelled bookings store `NULL`. MySQL allows multiple `NULL`s in a `UNIQUE` index, so cancelled rows stay saved and the slot can be booked again.
- `POST /api/book.php` skips the pre-check and runs `INSERT` directly inside a transaction. If two people hit **Book** together, MySQL lets one commit (`201`) and rejects the other with error `1062` (duplicate entry). PHP catches that and returns `409 Conflict`, and the page refreshes the free slots.

## Testing concurrent bookings

With the app running:

```bash
docker compose exec app php scripts/test-concurrency.php
```

It fires 10 simultaneous `POST /api/book.php` requests (separate sessions and CSRF tokens) for the same slot using `curl_multi` and checks that 1 returns `201` and 9 return `409`.

## What I left out

- Multiple stylists or services (just one schedule with 30-minute slots)
- SMS/email confirmations
- Customer-side cancel or reschedule links
- Multiple admin accounts / hashed DB users (just one env-based login for this assignment)
- Holidays or break hours
- Rate limiting on the booking endpoint

## Where I used AI tools

- Used an AI coding assistant to help set up the Docker/PHP/MySQL project files, CSS, concurrency test script, and review the generated-column unique index approach.
