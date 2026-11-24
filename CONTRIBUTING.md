## 1. Choose a testable piece of work

Create one short-lived branch for work that can be tested, reviewed, and merged together. A branch can cover several related Jira tickets. Keep the scope small enough to merge as soon as the work is ready.

| Branch | What to deliver |
| --- | --- |
| `feature/question-editor` | Add and edit QCM questions in a draft. Merge this before publication. |
| `feature/exam-publication` | Publish an exam and show it to eligible students. |
| `feature/student-exam-attempt` | Start a timed attempt and save answers. Merge this before integrating submission and grading. |
| `feature/attempt-grading` | Connect submission, expiry, and scoring. Develop scoring in parallel using agreed test data. |
| `feature/csv-imports` | Import students and questions using the shared CSV reader. |
| `feature/exam-reporting` | Build dashboards and reports that can be verified together. |

Before starting, check the Jira dependencies and acceptance criteria. Agree on shared routes, models, and migrations with teammates. For attempts and grading, agree on the attempt fields, deadline rule, and answer format first.

Move each ticket to **In Progress** when work starts. Create the branch from the latest `main`.

```powershell
git switch main
git pull --ff-only origin main
git switch -c feature/csv-imports
```

## 2. Keep each ticket traceable

Include the Jira key in each commit message. Commit reviewable changes as you finish them. For Laravel schema changes, coordinate migration order and add a new migration when modifying schema already merged into `main`.

```powershell
git status
git add path/to/changed-file
git diff --cached
git commit -m "EXAM-16 Add student CSV import"
git push -u origin feature/csv-imports
```

Replace the example path with the files you changed. Use `git push` for later commits on the same branch. Keep the working tree clean before syncing a feature branch with `git fetch origin` and `git merge origin/main`.

## 3. Review and merge

Open one pull request into `main` per branch. List the Jira keys and report the checks for each ticket. Use a draft PR if a teammate needs to see changes early. When the group is ready, request one teammate to review and track review in Jira using the status available on your board.
