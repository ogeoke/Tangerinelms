
# Tangerine LMS Installation Guide

Welcome to the Tangerine LMS installation guide. This guide will walk you through the steps to set up Tangerine LMS on your local or production server. Please make sure to meet all the prerequisites to ensure a smooth installation.

---

## Prerequisites

Before you begin, make sure your environment meets the following requirements:

- **PHP Version**: 8.2
- **Database**:
  - MySQL (recommended)
  - SQL Server (optional, see requirements for using SQL Server below)
- **Web Server**:
  - Apache or IIS

---

## 1. PHP and Extension Requirements

### PHP Extensions

Ensure the following PHP extensions are enabled:

- `pdo`
- `pdo_mysql` (for MySQL support)
- `pdo_sqlsrv` (for SQL Server support, see below)

To enable these extensions, locate your `php.ini` file and ensure each of the above extensions is enabled. You can enable an extension by removing the semicolon (`;`) before the extension name if it is commented out.

### MySQL Driver Installation

If you're using MySQL as your database, you’ll need the `pdo_mysql` driver. Most PHP distributions have this enabled by default. To confirm:

1. Open your terminal.
2. Run the following command:

   ```bash
   php -m | grep pdo_mysql
   ```

   If you do not see `pdo_mysql` in the output, open your `php.ini` file and ensure the line below is uncommented:

   ```ini
   extension=pdo_mysql
   ```

3. Restart your web server (Apache/IIS) to apply the changes.

### SQL Server Driver Installation

If you need to connect Tangerine LMS to a Microsoft SQL Server database, ensure the `pdo_sqlsrv` driver is installed and enabled. Follow these steps:

1. Download the Microsoft Drivers for PHP for SQL Server from the official [Microsoft page](https://learn.microsoft.com/en-us/sql/connect/php/download-drivers-php-sql-server?view=sql-server-ver16).
2. Place the extracted driver files that match your PHP version in your PHP extension directory. Typically, this path looks something like `C:\php\ext` on Windows.
3. Add or uncomment the following line in your `php.ini` file:

   ```ini
   extension=pdo_sqlsrv
   ```

4. Save and restart your web server.

---

## 2. Cloning the Repository

Clone the Tangerine LMS repository to your server:

```bash
git clone git@github.com:Zercom-Tech-Team/tangerine-mssql.git
cd tangerine-mssql
```

## 3. Set Up the Database

1. **Create a Database**: Create a new database on your MySQL or SQL Server instance where Tangerine LMS will store its data.

2. **Import the Database Script**: Choose the appropriate database script based on your database type:
   - For MySQL: Use `db/installation/mysql/mysql-script.sql`.
   - For SQL Server: Use `db/installation/mssql/mssql-script.sql`.

3. Import the selected script into the created database to set up the necessary tables and data.

## 4. Configure Database Connection

1. Copy the `config.dist.php` file to create a new `config.php` file if it doesn’t already exist:

   ```bash
   cp config.dist.php config.php
   ```

2. Open the `config.php` file and update the following variables to match your database configuration:

   ```php
    $cfg["db_type"] = "mysqli";   // Use "mssql" for SQL Server
    $cfg["db_host"] = "localhost"; // Your database host
    $cfg["db_user"] = "root";      // Your database username
    $cfg["db_pass"] = "";          // Your database password
    $cfg["db_name"] = "enterprise"; // Your database name
    $cfg["db_charset"] = "utf8";
   ```

> **Note**: If using SQL Server, set `$cfg["db_type"] = "mssql"` and ensure `pdo_sqlsrv` is properly configured as described in Step 1.

---

Enjoy using Tangerine LMS!