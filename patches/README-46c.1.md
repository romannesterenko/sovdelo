# 46c.1 — MCP anonymous discovery
Separate MCP rate limiting from workspace authenticated-user limiter. Avoid database lookup for missing bearer token. Add anonymous GET/POST and invalid-token regression tests. No migrations. Apply on top of 46c.
