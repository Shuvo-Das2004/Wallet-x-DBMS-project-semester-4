# WalletX - Payment Management System

WalletX is a mobile-based digital wallet simulation. It uses PHP and MySQL to provide a complete demo for sending money, mobile recharge, bill payments, education fees, toll and transport payments, and wallet top-ups.

## Key Features

- User registration and login
- Wallet balance and transaction history
- Send money between users
- Mobile recharge
- Electricity, gas, water, and cable bill payments
- Education institution fee payments
- Toll and transport payments
- Add money to the wallet
- Admin and Main Admin panels
- Enable or disable services and features
https://github.com/Shohan-Barua/Wallet-x-DBMS-project-semester-4/blob/master/README.md
## Academic Context

WalletX was developed as an academic project for a **Database Management System (DBMS) course**. The project demonstrates database design, SQL integration, CRUD operations, authentication, transactions, and role-based application management.

## Team

| Member | GitHub | Responsibilities |
|---|---|---|
| Shohan-Barua | [Shohan-Barua](https://github.com/Shohan-Barua) | Backend, database development and linux server configaration |
| Yeasin Hossain | [Yeasinhossain0](https://github.com/Yeasinhossain0) | UI design, Frontend and reports  |
| Shuvo Das | [Shuvo-Das2004](https://github.com/Shuvo-Das2004) | Frontend and database development |

## Technology

- PHP
- MySQL / MariaDB
- HTML and CSS
- JavaScript
- PDO database connection

## Requirements

- XAMPP or another Apache, PHP, and MySQL environment
- PHP 8 or newer
- MySQL 5.7+ or MariaDB
- A modern web browser

## Installation

1. Place the project in the XAMPP `htdocs` directory.
2. Start Apache and MySQL.
3. Open phpMyAdmin and import the database:

```sql
sql/walletx_db.sql
```

For an older or partially migrated installation, apply the required files from `sql/migrations/` in sequence.

## Configuration

Database settings are stored in [config/config.php](config/config.php):

```php
DB_HOST = 127.0.0.1
DB_NAME = walletx_db
DB_USER = root
DB_PASS = ""
APP_URL = /walletx
```

With XAMPP, the project is normally available at:

```text
http://localhost/walletx/
```

## Demo Accounts

The demo users in the SQL file share the following password:

| User | Email / Mobile | Password |
|---|---|---|
| Demo User | demo@walletx.local / 01700000000 | `password` |
| Rahim Ahmed | rahim@walletx.local / 01800000000 | `password` |

The administrator accounts are created during configuration and database setup:

| Role | Email |
|---|---|
| Main Admin | admin@walletx.com |
| Admin | admin2@walletx.com |
| Admin | admin3@walletx.com |

> Change the demo and administrator passwords before deploying the project.

## Screenshots

### Login Page

![Login Page](assets/Screenshots/log%20in%20psge.png)

### Sign-In Page

![Sign-In Page](assets/Screenshots/signinpage.png)

### Dashboard

![Dashboard](assets/Screenshots/Dashboard.png)

![Dashboard 2](assets/Screenshots/Dashboard%202.png)

### Add Money

![Add Money](assets/Screenshots/Add%20Money.png)

### Send Money

![Send Money](assets/Screenshots/send%20money.png)

### Pay Bills

![Pay Bills](assets/Screenshots/Pay%20Bills.png)

### Education Fee

![Education Fee](assets/Screenshots/Education%20Fee.png)

### Toll and Transport

![Toll and Transport](assets/Screenshots/Toll%20%26%20Transport.png)

## Project Structure

```text
walletx-master/
├── admin/
├── assets/
├── authorization/
├── config/
├── includes/
├── sql/
├── user/
└── index.php
```
