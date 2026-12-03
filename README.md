## My system: <LibreWiFi Tanaw: Public WiFi Vouchers>

**Developer:** <CHRISTIAN KYLE F. SENGCAY> (<BSIT-3C>)

### The problem in my own words
People at the plaza and library can use free WiFi. But some people stay online the whole day and make the internet slow for others. The WiFi codes are only written on paper and they never end. My system will give every person a fair amount of WiFi time every day so everyone can use it.

### Roles
| Role | What they can do |
| --- | --- |
| IT STAFF  | Make and fix the WiFi places. See who is using the WiFi. |
| RESIDENT  | Get one WiFi code every day and see their own time. |

### Resources (my database tables)
| Resource | Fields |
| --- | --- |
| Hotspots | id, name, location, status |
| Vouchers |id, code, minutes, expiry, resident_id |
| Usage sessions | id, voucher_id, hotspot_id, start_time, minutes_used |

### Key feature
Every person can get only one WiFi code per day. If they already used all their time, the system will say “no more”. This check is done in PHP so no one can cheat.

### Rules (who can do what)
- Only IT Staff can make or change the WiFi places.
- Residents can get only one code every day.
- Residents can only see their own codes and time.
- When the daily time is finished, they cannot connect again.

## Run locally

1. Start Apache and MySQL in XAMPP, then import `database.sql` with phpMyAdmin.
2. Copy `api/config.local.example.php` to `api/config.local.php` and set the MySQL credentials. The example database name matches `database.sql`.
3. From the repository root, run `npm --prefix frontend install` and `npm --prefix frontend run dev`.
4. Open the Vite URL shown in the terminal (usually `http://localhost:5173`).
```

## Final project checklist

### 1️⃣ From API to Page

### 2️⃣ Add, Edit, Delete

### 3️⃣ Login, Roles, Logout

### 4️⃣ Key Feature and Errors

### 5️⃣ Build, Staging, Pull Request