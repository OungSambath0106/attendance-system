# Repository instructions

- Keep the Laravel API in backend and the JSX SPA in frontend.
- Use attendance_system for local development. Never reset a populated database.
- Branch-scoped authorized IP matching is mandatory for employee clock-in. Clock-out can use any network.
- Store attendance timestamps in UTC and keep original attendance logs immutable.
- Run phase-specific checks before claiming verification.
