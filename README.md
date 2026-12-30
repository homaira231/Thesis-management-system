# University Research & Thesis Management System (UniThesis RTMS)

Complete web-based University Thesis & Research Management System supporting end-to-end thesis governance from group formation and proposal approval to weekly tracking, AI research tools, defense scheduling, and examiner evaluation.

## Quick Setup (XAMPP on Windows)

1. Open **XAMPP Control Panel** and start **Apache** and **MySQL**.
2. Place this folder in `C:\xampp\htdocs\Thesis management`.
3. Open your browser and visit:
   `http://localhost/Thesis%20management/`
4. **Zero-Config Auto-Setup:** On first load, `config/database.php` automatically creates the `university_thesis_db` MySQL database, imports `database/schema.sql`, and seeds departments, semesters, demo users, research groups, proposals, weekly reports, meetings, and a scheduled defense.

## Demo Login Accounts (Password for all: `123456`)

| Role | Email | Notes |
|---|---|---|
| **Student (Group Leader)** | `rafiq.student@university.edu` | Group `BCSE-F26-01` (VisionCare AI) |
| **Student (Unassigned)** | `nabila.student@university.edu` | Can create a new group or be added |
| **Supervisor** | `tanvir.cse@university.edu` | Supervising VisionCare AI |
| **Admin / Coordinator** | `admin@university.edu` | Full governance, assignment, defense & reports |
| **Examiner** | `kamrul.examiner@university.edu` | Assigned to AgroSense IoT defense board |

*(One-click demo autofill buttons are also available on the Sign In page.)*
