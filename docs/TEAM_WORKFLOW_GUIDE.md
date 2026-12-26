# Ambo University CMS — Team Workflow Guide

> A quick reference for the whole team: who does what, how a complaint moves, and the rules the code enforces. Updated 6 Dec 2026.

---

## 1. The system in 30 seconds

1. **Two tracks, chosen by the complaint's category.**
   * **Academic** (grades, exams, attendance): the **Head of Department (HoD)** triages, the **teacher** named by the student re-checks it, the HoD decides. Appeals go to the **VPAA**.
   * **Disciplinary** (harassment, bribery, threats): goes **straight to the Disciplinary Committee**. The teacher is never shown the case. The Committee recommends a penalty, the **University Council** keeps, increases or decreases it, and the **President** endorses it in a decree.
2. **Students always log in**, but can **seal their identity** so the teacher never sees their name.
3. **Nobody handles a complaint about themselves.** A complaint naming the department's own HoD is handled by the **VPAA** instead.
4. **Only the President** can suspend, fine or dismiss staff, by decree.
5. **Same complaint from different students:** each student keeps their own private reference and identity isolation, while the HoD/VPAA (academic) or Disciplinary Committee (disciplinary) can link matching complaints under one **Primary Case** and optionally propagate shared actions across them (except false-complaint warnings, which remain individual).

---

## 2. How a complaint moves

```mermaid
flowchart LR
    subgraph A["Academic"]
        direction TB
        A1["Student files<br/>names the teacher"] --> A2{"Names the<br/>department's HoD?"}
        A2 -->|no| A3["HoD triages"]
        A2 -->|yes| A3v["VPAA triages<br/>in the HoD's place"]
        A3 --> A4["Teacher re-checks"]
        A3v --> A4
        A4 --> A5{"Decision"}
        A5 -->|upheld| A6["Grade corrected<br/>Registrar told"]
        A5 -->|"not upheld<br/>(facts stated)"| A7["Declined, no warning"]
        A5 -->|"false complaint<br/>(facts, proof optional)"| A8["Declined + warning"]
        A6 & A7 & A8 --> A9["7 days to appeal<br/>to the VPAA"]
    end
    subgraph D["Disciplinary"]
        direction TB
        D1["Student files"] --> D2["Disciplinary Committee<br/>hearing"]
        D2 --> D3["Committee recommends<br/>a penalty"]
        D3 --> D4["University Council:<br/>keep / increase / decrease<br/>(recorded by the Committee & sent to President)"]
        D4 --> D5["President receives the Council's decision<br/>and issues the decree;<br/>teacher told the decision only"]
        D5 --> D6["7 days to appeal<br/>to the President"]
        D4 -.->|"President sends back<br/>(reason from a list or own words;<br/>48 h to set the new hearing date)"| D2
    end
```

---

## 3. Who does what

| Role (key) | Main page | Can | Cannot |
| :--- | :--- | :--- | :--- |
| **Student** (`student`) | `student_dashboard.html` | File a complaint and name the teacher; seal identity; track it; withdraw an academic complaint; appeal within 7 days | File without logging in; withdraw a disciplinary complaint |
| **Teacher** (`teacher`) | `teacher_dashboard.html` | See academic complaints about them once the HoD sends them on; respond with evidence; see the final decision of a disciplinary case about them and submit a 7-day appeal to the President directly from their dashboard after receiving the decision | See a sealed student's name; see any disciplinary case file; appeal before a final decision is issued |
| **Head of Department** (`hod`) | `admin_dashboard.html` | Triage academic complaints; confirm or correct the teacher named; endorse grade changes; decline (**not upheld**, **needs student identity** for unsolvable sealed individual cases, or **false complaint** with written facts and optional proof); refer to the Disciplinary Committee; keep the course list (`roster.html`) | Handle a complaint about themselves (the VPAA does; they answer it as the teacher); see disciplinary cases |
| **Gender Directorate** (`gender`) | `admin_dashboard.html` | Read gender-related disciplinary cases | Act on any case |
| **Disciplinary Committee** (`dc`) | `committee_dashboard.html` | Hear disciplinary cases about **staff and students**; recommend a penalty; record the University Council's decision & signed minutes and send to the President; decide the penalty in a **student conduct case** (repeated false complaints), naming the rule it rests on | Issue a staff penalty itself (it goes to the Council and President) |
| **President / VPAA** (`president`) | `committee_dashboard.html?view=executive` | VPAA: academic appeals, and complaints that name an HoD. President: endorse the decree after the Committee records the Council's decision, remand, decide appeals | Triage ordinary academic complaints |
| **System administrator** (`sysadmin`) | `sysadmin_dashboard.html` | Accounts, roles, the current semester, help with course lists. Granting `dc`, `president` or `sysadmin` needs a **second** administrator | **See any complaint**; change their own role; approve their own request |

The University Council has **no login**: the Disciplinary Committee records its decision, uploads the signed minutes, and forwards the case to the President.

---

## 4. False complaints

| Step | Rule |
| :--- | :--- |
| Decision | **Not upheld** = made in good faith; no warning. **False complaint** = the student knew it was untrue; needs at least 30 characters of facts (staff proof is optional); gives a warning. Every decline states its facts. |
| Counting | A warning counts only once **confirmed**: the 7-day appeal to the VPAA passed unused, or the VPAA refused the appeal. |
| Expiry | A confirmed warning stops counting **one academic year** later. The record is kept. |
| Two active warnings | A **student conduct case** opens for the Disciplinary Committee, which decides the penalty under Ambo University's rules and the Ethiopian Higher Education Proclamation, and names the rule. The student may appeal to the President within 7 days. |

---

## 5. Rules for the codebase

1. **University words, not helpdesk words.** "Refer to the Disciplinary Committee", "Endorse grade", "Issue decree"; never "Close ticket".
2. **Never show a sealed complainant to a teacher.** Show `🔒 Sealed identity` and "Verified enrolled student".
3. **Only a presidential decree** suspends, fines or dismisses staff.
4. **Mobile first.** Touch targets at least 44 px; inputs at least 16 px so iOS doesn't zoom.
5. **Internal keys.** Users never see them; screens show the labels in `getStatusLabel` (`assets/js/app.js`).

   | Key | Means | Old keys (still read, never written) |
   | :--- | :--- | :--- |
   | `hod` | Head of Department | `admin` |
   | `dc` | Disciplinary Committee (staff and students) | `committee`, `asdc` |
   | `gender` | Gender Directorate (read-only) | |
   | `president` | President, and the VPAA | |
   | `sysadmin` | System administrator (University ICT); never sees complaints | |
   | `disciplinary` (track) | Disciplinary cases | `misconduct` |
   | `dc_intake`, `dc_hearing` (statuses) | With the Disciplinary Committee | `asdc_intake`, `asdc_hearing` |
   | `handler_role` (complaint) | `hod`, or `president` when the complaint names the department's HoD | |

   Never reuse `admin` or `asdc` for a new role: old logins and audit entries still use them. Old audit entries are never rewritten, because each entry's hash covers its role. File names (`admin_dashboard.html`, `committee_dashboard.html`) and CSS names (`badge-track-misconduct`) were left as they are.
6. **Teachers are matched by staff ID, never by name.** The course list (`course_offerings`) is per semester. A complaint keeps the teacher it was filed against.
7. **Everything administrative is logged** in `admin_audit_log`, which the database won't let anyone edit or delete.
8. **Run `php tests/run_tests.php` before every push.**
