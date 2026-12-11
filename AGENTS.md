# AGENTS.md

> Instructions for AI coding agents and automated tools working on the STMS project.

## Project Context

STMS (Sports Tournament Management System) is a large-scale, multi-tenant sports tournament management platform. The system must remain generic, configurable, and scalable to support everything from school-level tournaments to international multi-sport events.

## Mandatory Reading Order

Before performing any task, **always** read the following files in order:

1. `CLAUDE.md`
2. `AGENTS.md` (this file)
3. `CURRENT_STATE.md` (root) — honest snapshot of what is actually built vs the target
4. `ROADMAP.md`
5. `TODOS.md`
6. `CHANGELOG.md`
7. `docs/README.md` — documentation index and source-of-truth rules
8. `docs/adr/*`
9. `docs/architecture/*`
10. `docs/database/*`

Documentation takes precedence over assumptions. Docs marked as historical/superseded (everything under `docs/archive/`, dated `docs/audits/*`) must not be used as evidence of current status.

## Core Rules for AI Agents

### 1. Focus on Current Milestone Only
- Always follow the **P0 — Release blockers production** section in `TODOS.md` (current priority), then the P1 sections.
- Do **not** work on future phases (Accreditation, Live Scoring, Mobile App, AI, etc.) unless explicitly instructed.
- MVP milestones M0–M6 are complete (see `ROADMAP.md`); current work is release hardening.

### 2. Technical Rules
All architecture, domain, backend, UI, testing and deploy rules live in `CLAUDE.md`, which is the single source of truth. Do not copy them here. Remember in particular:
- The production server folder is the live site: work in a separate clone, never on the server (`CLAUDE.md` §1).
- Services + Actions, tenant scoping on `organization_id`, no hardcoded sport logic, shadcn/ui only.
- Update `TODOS.md`/`CHANGELOG.md` when behaviour changes, and `docs/adr/` when the architecture changes.

## Prohibited Actions

- Do not introduce new UI libraries.
- Do not hardcode business logic related to specific sports or tournaments.
- Do not skip the planning phase.
- Do not work on features outside the current milestone without approval.
- Do not modify core Laravel files unless absolutely necessary.

## Preferred Patterns

- React Hook Form + Zod for forms
- Other patterns (Services, Actions, Policies, TanStack Table): see `CLAUDE.md`

## Communication

When making significant architectural decisions or encountering blockers, document them clearly and update the relevant ADR or `TODOS.md`.

## Current Focus

Refer to `TODOS.md` → **P0 — Release blockers production** section for the latest development priority.

---

**Note**: This file covers the workflow; the technical rules are in `CLAUDE.md`.
