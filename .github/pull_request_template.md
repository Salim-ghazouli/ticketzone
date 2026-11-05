<!-- .github/pull_request_template.md -->

## Summary

-   **Use Case / Issue:** `UC-___`
-   **Layer(s) touched:** `[ ] Migration  [ ] Repository  [ ] Service  [ ] Controller/Request  [ ] Tests`

## Architectural & Security Checklist

-   [ ] Controller calls exactly ONE Service method via a `readonly` DTO and returns an `ApiResource`.
-   [ ] No `SELECT *`, no N+1 queries, and all `UPDATE`/`DELETE` verify affected rows.
-   [ ] Queries are scoped to authenticated ownership (IDOR prevention) with Policy authorization.
-   [ ] Money handled strictly as `string` / `BCMath` (`DECIMAL(12,2)`), timestamps in `UTC`.
-   [ ] Pest Feature & Unit tests added and passing on MySQL 8.4 (`Pint` + `Larastan L8` clean).
