
# Architecture Decisions

This document records important architectural decisions, technical
choices, trade-offs, and resolutions of ambiguous requirements
made during the development of Flash-Drop Inventory API.

## Decision 001: UUID Primary Keys

**Decision:** Use UUID primary keys for users, drops, and reservations.

**Reason:** The assignment explicitly requires UUID-only domain tables.

**Alternative:** Auto-incrementing integer primary keys.

**Trade-off:** UUIDs provide non-sequential identifiers but require
more storage than integer IDs.

## Decision 002: Laravel Sanctum Authentication

**Decision:** Use Laravel Sanctum for API token authentication.

**Reason:** Sanctum is required by the assignment and integrates
directly with Laravel authentication.

**Alternative:** JWT authentication.

**Trade-off:** Sanctum offers straightforward token management
within Laravel, while JWT would introduce additional complexity.

## Decision 003: Layered Architecture

**Decision:** Separate application responsibilities into
Form Requests, Controllers, Services, Repositories, and API Resources.

**Reason:** Maintain separation of concerns and make the application
easier to test and maintain.

**Alternative:** Implement validation, business logic, database
queries, and responses directly inside controllers.

**Trade-off:** More classes and initial setup, but better
organization and testability.
