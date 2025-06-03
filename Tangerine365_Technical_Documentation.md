# Tangerine365 - Technical Specification and Documentation

**Version:** 1.0
**Date:** October 26, 2023 (Generated based on available project files)

**Disclaimer:** This document is generated based on the analysis of provided project files (`readme.md`, `appearanceStyles.md`, `license.txt`, `DevDocs.md`). It does not represent an exhaustive analysis of the entire codebase.

---

## 1. Introduction

### 1.1. Purpose

This document provides a technical overview, specifications, and operational guidelines for the Tangerine365 Enterprise Learning Management System. It is intended for developers, administrators, and technical stakeholders.

### 1.2. Scope

The information contained herein is derived from project documentation files. It covers:

- Project Overview and Core Functionality
- High-Level System Architecture and Technology Stack (inferred)
- Key Operational Aspects
- Customization and Branding Guidelines
- Licensing and Trademark Information
- Development and Contribution Notes

---

## 2. Project Overview

### 2.1. Product Description

Tangerine365 is an Enterprise Learning Management System (LMS) specifically designed to meet the needs of corporate training. It enables organizations to:

- Deliver internal training to employees.
- Implement an extended enterprise LMS, providing tailored training experiences for partners, dealers, and sellers, each with distinct courses and branding.
- Function as a content hub for selling off-the-shelf courses to customers.

### 2.2. Core Features

- User and course management
- Content delivery and tracking
- Customizable branding and theming per audience segment
- E-commerce capabilities for course sales
- Reporting and analytics

### 2.3. Project Origin

Tangerine365 is based on Docebo 4.0.5 CE (Community Edition), originally developed between 2008-2012.

### 2.4. Official Website

- https://www.tangerine365.com

---

## 3. System Architecture (High-Level)

### 3.1. Foundation

- **Base System:** Docebo 4.0.5 CE

### 3.2. Technology Stack (Inferred)

Given the XAMPP environment path (`/Applications/XAMPP/xamppfiles/htdocs/`) and the nature of Docebo, the likely technology stack includes:

- **Server-side Language:** PHP
- **Web Server:** Apache (commonly part of XAMPP)
- **Database:** MySQL or MariaDB (commonly part of XAMPP and used by Docebo)
- **Operating System:** Platform-independent for the server (runs on XAMPP which is cross-platform).

---

## 4. Key Operational Aspects

### 4.1. Super Administrator Accounts

**Critical Note:** As per `license.txt` (Section 13):

> "THIS APPLICATION INCLUDES TWO DEFAULT SUPER ADMIN ACCOUNTS.
> THESE ACCOUNTS CANNOT BE DELETED UNDER ANY CIRCUMSTANCES. DELETING THESE ACCOUNTS COULD COMPROMISE THE APPLICATION'S FUNCTIONALITY AND SIGNIFICANTLY HINDER SUPPORT SERVICES."

Administrators must be aware of this constraint and ensure these accounts remain active and secure.

---

## 5. Customization and Branding

### 5.1. Application Logo

The application supports custom logos. For optimal display, adhere to the following specifications (from `appearanceStyles.md`):

- **Square Logos (1:1 aspect ratio):**
  - Ideal size: 200x200 pixels (or scale proportionally).
- **Rectangular Logos (width greater than height):**
  - Common size: 250x100 pixels (2.5:1 aspect ratio).
  - Width should ideally be between 200-300 pixels, adjust height accordingly.
- **Inverse Rectangular Logos (height greater than width):**
  - Common size: 160x200 pixels (1:1.25 aspect ratio).
  - Height should ideally be between 200-300 pixels, adjust width proportionally.

### 5.2. Color Scheme

- A "Color scheme interface for ease change of color" is a planned feature (as per `DevDocs.md`). This will allow for easier customization of the application's visual appearance.

### 5.3. Footer Credits

- The hardcoded "Powered by Tangerine365 CE" credit **must NOT be removed**.
- Users are welcome to add their own credits to the page footer using the provided configuration options in the application.

---

## 6. Licensing and Trademark

### 6.1. Software License

- **License:** GNU General Public License v2.0 (GNU GPL v2.0)
- **Full License Text:** Refer to the `license.txt` file included with the software.
- **Online Reference:** https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
- This applies to both Tangerine365 and its base, Docebo 4.0.5 CE.

### 6.2. Attribution

- The "Powered by Tangerine365 CE" credit in the application footer is mandatory and must remain visible, respecting the work of project partners and the community.

### 6.3. Trademark

- "Tangerine365" is a registered trademark owned by Zercom systems.

---

## 7. Development and Contribution

### 7.1. Project Governance: TANGERINE.ASSOCIATION

The Tangerine365 project is led and maintained by the **tangerine.association**, established in January 2017. Its primary purposes are:

- **Protecting:** The product and brand, ensuring project continuity.
- **Directing:** Software development, maintenance, and product growth activities.
- **Promoting:** Tangerine365 through marketing, events, and webinars.
- **Coordinating:** The community of adopters and nurturing the ecosystem.
- **Association Website:** https://association.tangerine365.com/

### 7.2. Developer Notes

For detailed developer information, including coding standards and further technical notes, refer to `DevDocs.md`.

#### 7.2.1. Git Usage (from `DevDocs.md`)

- **Stop tracking a file (keep local changes):**
  ```bash
  git update-index --assume-unchanged <file>
  ```
- **Remove file from index (e.g., to add to `.gitignore`):**
  ```bash
  git rm --cached <file>
  ```
- **Remove folder recursively from index (e.g., to add to `.gitignore`):**
  ```bash
  git rm -r --cached <folder>
  ```

### 7.3. Roadmap / Planned Features (from `DevDocs.md`)

- **Color Scheme Interface:** An interface to facilitate easy changes to the application's color scheme.

---

## 8. Further Information

- **Main Project Website:** https://www.tangerine365.com
- **Tangerine Association:** https://association.tangerine365.com/
- **Developer Documentation:** See `DevDocs.md` in the project root.
- **License Details:** See `license.txt` in the project root.

---

## End of Document
