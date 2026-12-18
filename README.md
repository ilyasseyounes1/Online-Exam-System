# Online Exam System

[![CI](https://github.com/ilyasseyounes1/Online-Exam-System/actions/workflows/ci.yml/badge.svg)](https://github.com/ilyasseyounes1/Online-Exam-System/actions/workflows/ci.yml)

A web platform for creating, taking, and automatically grading online exams. A Master's in Information Systems Engineering (ISI) project at the Faculty of Sciences Semlalia, Cadi Ayyad University.

This README describes the planned features and structure for V1.

## User roles

| Role | Navigation | Features |
| --- | --- | --- |
| Student | Dashboard · My Exams · My Results | Sign in with an academic email address, start or resume an exam, and view personal results once published. |
| Teacher | Dashboard · My Exams | Create and publish their own exams, track completed attempts, view group averages, and export results. |
| Administrator | Dashboard · All Exams · Students · Teachers · Groups | Manage accounts and groups, import students, create or publish exams, and view platform-wide statistics. |

All users share a sign-in page. The sidebar and dashboard adapt to each role. The server checks permissions for every action.

## Exam workflow

1. **Prepare.** A teacher or administrator creates a draft, selects one or more groups, and sets the exam window and duration. Questions can be added manually or imported from CSV. Each question has at least two options, one correct answer, and a point value. Classic multiple-choice questions and answer cards use the same grading logic.
2. **Publish.** The server validates the exam, records one enrollment per student, and saves each student's group at publication. Questions, points, groups, and the schedule are then locked.
3. **Take the exam.** Each enrolled student gets one attempt. The deadline is the earlier of the exam closing time and the attempt start time plus the duration. Refreshing restores the saved answers and the same deadline.
4. **Grade.** On submission or expiry, the server closes the attempt and calculates the score. Correct answers earn full points for the question. Incorrect and unanswered questions earn zero.
5. **Release results.** Results can be published when the exam has closed and all attempts have been finalized. Students see their score out of the total points, or “Absent” if they never started. Group averages include zero scores and exclude absences.

```mermaid
stateDiagram-v2
    state "Upcoming" as Upcoming
    state "Results published" as ResultsPublished
    [*] --> Draft
    Draft --> Upcoming : Publish exam
    Upcoming --> Open : Opening time
    Open --> Closed : Closing time
    Closed --> ResultsPublished : Publish results
```

## Architecture

A Laravel monolith with Blade, JavaScript, and MySQL. Controllers handle requests, policies enforce permissions, and services apply the rules for publishing, taking, and grading exams.

```mermaid
flowchart TD
    A["Browser · Blade and JavaScript"] --> B["Laravel routes and controllers"]
    B --> C["Validation and policies"]
    C --> D["Application services"]
    J["Scheduled command to close expired attempts"] --> D
    D --> E[("Eloquent and MySQL")]
```

| Technology | Purpose |
| --- | --- |
| PHP · Laravel | Sessions, authorization, business logic, migrations, and scheduling |
| Blade · HTML · CSS | Pages, forms, and navigation |
| JavaScript · Vite | Exam timer, answer saving, and asset bundling |
| MySQL · Eloquent | Persistence, constraints, and transactions |
| Composer · Node.js · npm | Dependency management and frontend tooling |

### Data model

```mermaid
erDiagram
    USER ||--o{ EXAM : creates
    GROUP o|--o{ USER : groups
    EXAM ||--o{ EXAM_GROUP : has
    GROUP ||--o{ EXAM_GROUP : targets
    EXAM ||--o{ EXAM_ENROLLMENT : enrolls
    USER ||--o{ EXAM_ENROLLMENT : participates
    GROUP ||--o{ EXAM_ENROLLMENT : records_group
    EXAM ||--o{ QUESTION : contains
    QUESTION ||--o{ CHOICE : offers
    EXAM_ENROLLMENT ||--o| ATTEMPT : allows
    ATTEMPT ||--o{ ANSWER : contains
    QUESTION ||--o{ ANSWER : answers
    CHOICE ||--o{ ANSWER : selects
```

The answer key stays on the server. Unique constraints enforce one assignment per exam and group, one enrollment per exam and student, one attempt per enrollment, and one answer per attempt and question. Saving answers and closing attempts use the same attempt lock.

## Planned repository structure

```text
online-exam-system/
├── app/
│   ├── Console/Commands/CloseExpiredAttempts.php
│   ├── Http/
│   │   ├── Controllers/{Auth,Admin,Teacher,Student}/
│   │   └── Requests/
│   ├── Models/
│   ├── Policies/
│   └── Services/
├── database/
│   ├── migrations/
│   └── seeders/DemoSeeder.php
├── resources/
│   ├── js/exam-attempt.js
│   └── views/{layouts,auth,admin,teacher,student,exams}/
├── routes/
│   ├── web.php
│   └── console.php
├── tests/Feature/
├── .env.example
└── README.md
```

## Local setup

Once the Laravel project has been initialized, install **PHP**, **Composer**, **Node.js with npm**, and **MySQL**. Use the versions specified by the project's dependency files.

1. From the repository root, install dependencies and create the local environment file.

   ```bash
   composer install
   npm install
   npm run build
   cp .env.example .env
   php artisan key:generate
   ```

   In PowerShell, use `Copy-Item .env.example .env` to copy the file.

2. Create a local MySQL database. Set `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env`. Then run the migrations and load the demo data.

   ```bash
   php artisan migrate --seed
   ```

3. Run each command in a separate terminal, then open [localhost:8000](http://localhost:8000).

   ```bash
   php artisan serve
   npm run dev
   php artisan schedule:work
   ```

## Run with Docker (optional)

Docker is **not** needed for daily work: the local setup above keeps working as before. Use Docker when you want the whole app (web server, MySQL, scheduler) with one command, for example on a machine without PHP or MySQL, or for a demo.

From the `online-exam-system` folder:

```bash
cp .env.example .env
php artisan key:generate        # or: docker compose run --rm app php artisan key:generate --show, then paste it into .env
docker compose up -d --build    # http://localhost:8000
docker compose exec app php artisan db:seed   # demo accounts
```

| Service | What it runs | Port on your PC |
| --- | --- | --- |
| `app` | PHP 8.3 + Apache, runs the migrations on start | `8000` |
| `db` | MySQL 8.0, data kept in the `db-data` volume | `3307` |
| `scheduler` | `php artisan schedule:work` | none |

Only MySQL, keeping `php artisan serve` locally: `docker compose up -d db`, then set `DB_PORT=3307`, `DB_USERNAME=exam`, `DB_PASSWORD=exam_local_only` in `.env`.

Stop everything with `docker compose down` (add `-v` to also delete the database).

## CI/CD

| Workflow | When | What it does |
| --- | --- | --- |
| [`ci.yml`](.github/workflows/ci.yml) | Every push and pull request | Installs dependencies, builds the assets, runs the test suite on PHP 8.3 + MySQL 8 |
| [`docker.yml`](.github/workflows/docker.yml) | Pull requests to `main` | Checks that the Docker image builds |
| | Every merge to `main` | Publishes the image to `ghcr.io/ilyasseyounes1/online-exam-system` (`latest` and the commit SHA) |

`composer.lock` and `package-lock.json` are committed so CI, Docker and every developer install the same versions. After adding a package, commit the updated lock file.

## CSV templates

### Import students

Create the groups before importing students. When reimporting, the system matches students by their Apogée number and preserves their current passwords.

```csv
first_name,last_name,apogee,academic_email,birth_year,group_code
Sara,Amrani,24012345,sara.amrani@example.edu,2004,ISI-M1-A
```

In the demo, the initial password follows the format `apogee@birthYear`, for example `24012345@2004`. Students can keep it or change it in their account settings. Use fictional records with this password format.

### Import questions

Each row adds a question to the draft worth **1 point by default**. Before publishing, mark one correct option for each question and adjust the points as needed.

```csv
question,option_a,option_b,option_c,option_d
What is the capital of Morocco?,Casablanca,Rabat,Marrakech,Fez
```

## Acceptance tests

- Import students, then reimport a student with a new group and verify their password still works.
- Import questions and verify that publication requires exactly one correct answer per question.
- Publish an exam for several groups and verify that each eligible student has one enrollment.
- Refresh an active attempt and verify that saved answers and the deadline are restored.
- Test a late answer, a duplicate submission, and automatic grading.
- Publish results and verify that students see only their own scores. Check group averages and the CSV export.

## Team

**Ilyasse YOUNESS**, **Mohamed DADA**, and **Ilyass OURAHOU**  
Supervisor — **Pr. Abdelouafi Ikidid**
