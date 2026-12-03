# Documentation

Diagrams and supporting material for the AIU Laundry Management System.

| File | What it shows | Referenced from |
| --- | --- | --- |
| [`erd.png`](erd.png) | Entity-relationship diagram of the PostgreSQL schema | [`README.md`](../README.md), [`PRD.md`](../PRD.md) |
| [`architecture.png`](architecture.png) | Original three-tier architecture diagram | — |
| [`architecture-render.svg`](architecture-render.svg) | Render static frontend and Docker API with Aiven PostgreSQL | [`PRD.md`](../PRD.md), [`DEPLOYMENT.md`](../DEPLOYMENT.md) |
| `deployment.png` | _To add after deployment:_ the deployed system (browser, frontend host, API host, database) | [`DEPLOYMENT.md`](../DEPLOYMENT.md) §2 |
| [`FEATURE_PLAN.md`](FEATURE_PLAN.md) | Full feature plan: admin/staff/student views, security, no-show strike policy, roadmap | — |
| [`system-spec.yml`](system-spec.yml) | The whole system as data: roles, rules, hours, machines, seed data, tables, every endpoint, decisions, built vs planned | — |

## Project documents (repository root)

| Document | Purpose |
| --- | --- |
| [`README.md`](../README.md) | Overview, setup, demo logins, endpoint table, level-up features |
| [`PRD.md`](../PRD.md) | Product requirements: problem, roles, user stories, business rules, data model |
| [`DECISIONS.md`](../DECISIONS.md) | Design decisions and the alternatives considered |
| [`PROMPTS.md`](../PROMPTS.md) | AI usage log, one entry per commit |
| [`DEPLOYMENT.md`](../DEPLOYMENT.md) | Hosting, environment variables, security controls, performance |
| [`frontend/README.md`](../frontend/README.md) | Frontend commands and folder structure |
