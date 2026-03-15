---
name: feedback_test_coverage
description: Always write tests for new code — user expects 100% coverage on all new features
type: feedback
---

Always write Pest tests for every new feature, action, job, and controller method.

**Why:** User wants 100% test coverage. The project currently has low coverage (22.1%) and they want all new code to be fully tested going forward.

**How to apply:** During the Implement step (step 8), write tests alongside the code — not as a separate step. Every new action, job, controller method, and frontend interaction should have corresponding Pest tests before moving to lint/commit. Include happy path, edge cases, and error scenarios.
