# Create README.md file with comprehensive documentation for the plugin
readme = r"""# Company Attendance (WordPress Plugin)

Manage **attendance**, **leave**, **pay/allowances** and **tasks** in one consolidated plugin.  
This build ships a refined admin UI (shorter menus, tabbed pages), a **Telegram reminder** for attendance, and a robust **Recurring Tasks** engine with **idempotent spawn**, **de-duplication**, and daily **cron**.

---

## Table of Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Upgrade from older versions](#upgrade-from-older-versions)
- [Folder structure](#folder-structure)
- [Capabilities (roles/permissions)](#capabilities-rolespermissions)
- [Settings](#settings)
  - [Attendance](#attendance)
  - [Leave](#leave)
  - [Pay & Allowances](#pay--allowances)
  - [Telegram reminders](#telegram-reminders)
- [Tasks](#tasks)
  - [Views](#views)
  - [Recurring Tasks](#recurring-tasks)
  - [Calendar behavior (real vs. ghost)](#calendar-behavior-real-vs-ghost)
- [Cron](#cron)
- [One-time Data Repair](#one-time-data-repair)
- [Troubleshooting](#troubleshooting)
- [Customization (filters)](#customization-filters)
- [Security & Nonces](#security--nonces)
- [Development Notes](#development-notes)
- [License](#license)

---

## Features

- **Attendance**
  - Shift configuration (in/out, break), **Standard working days per month** (persisted after Save).
  - Optional **Telegram** reminder *X minutes before out time*.

- **Leave**
  - Clean, tabbed interface under **Leave**: *Create Request*, *Approve Requests*, *Request List*.
  - Duplicate top-level menu items are removed; everything sits under the expected parent menu.

- **Pay & Allowances**
  - Tabs under **Settings**: *Salary Config* / *Allowances* / *HR Allowances*.
  - Stays on the same page (tabs), no need to jump back to Settings after each view.

- **Tasks**
  - Tabs: *List*, *Board*, *Calendar (Month)*, *My Tasks*, *Recurring*.
  - CRUD, assignment, status transitions (*todo, in\_progress, done, on\_hold, canceled*).
  - **Checklist** (add/toggle/reorder), **Comments**.
  - **Permissions**: view all / manage / assign / approve / create own (pending approval).

- **Recurring Tasks**
  - Templates with weekdays (1..7 = Mon..Sun), optional start/due times, priority, assignees, **ON/OFF**.
  - **Idempotent spawn** per template/day (won’t create duplicates even if triggered multiple times).
  - **Cleanup** when a template is changed or turned OFF (removes future tasks that don’t match).
  - Daily **cron** spawns today’s tasks; optional preload days (e.g., spawn 30 days ahead).

- **Calendar**
  - Combines **real tasks** (spawned) and **ghost occurrences** (from templates).
  - **No duplicates**: if a real task exists on a day for a template, the ghost is suppressed.
  - Templates set to **OFF** are hidden on the calendar.

---

## Requirements

- WordPress **5.8+** (recommended **6.x**)
- PHP **7.4+** (recommended **8.0+**)
- Working cron:
  - WP-Cron enabled, or a server cron pinging `wp-cron.php` regularly.

---

## Installation

1. Copy the plugin folder to:  
   `wp-content/plugins/company-attendance/`
2. Activate via **Plugins** in the WordPress admin.
3. Go to **Settings** and configure attendance, pay/allowances, Telegram (optional).
4. Go to **Tasks → Recurring** to create templates if you need repeating tasks.

> **Important:** The plugin **does not spawn tasks just by opening pages**. Spawning is performed by **cron** and when you **Save / Toggle** a recurring template.

---

## Upgrade from older versions

If you are upgrading from a version that previously created recurring tasks **without** `recurring_id` or spawned tasks while viewing pages, please run the **One-time Data Repair** (see below). This will:

- Attach `recurring_id` to legacy future tasks that match a template (by `title + created_by` and weekday).
- Remove duplicates **within the same date** (keep the oldest ID).
- Remove future tasks of **OFF** templates.

This cleanup ensures lists and calendar stop showing duplicates and the DB size stops growing unexpectedly.

---

## Folder structure

