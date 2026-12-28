## Command Execution Policy

### Timeouts and Polling

- Never use infinite or unbounded `while` or `until` loops.
- Never poll Docker, files, ports, processes, or services indefinitely.
- Every polling loop MUST have a hard timeout.
- Prefer checking the exit status of the command that caused a state change instead of polling for the resulting state.
- Use short polling intervals when polling is unavoidable.
- If a command exceeds its expected duration, stop and diagnose the cause instead of continuing to wait.

### Docker

- Do not rebuild Docker images unless the requested change requires rebuilding the image.
- Do not poll for a Docker image to appear after a build.
- Run `docker build` in the foreground and use its exit code.
- If a Docker build fails, report the failure immediately instead of retrying or waiting.
- Do not repeatedly restart or rebuild containers without diagnosing the underlying problem.

### Tests and Builds

- Prefer targeted tests during development.
- Do not run the entire test suite when a targeted test can validate the change.
- Do not run production asset builds unless required for the task or final verification.
- Do not repeatedly rerun failed tests without diagnosing the failure first.

### Long-Running Commands

- Avoid background processes unless they are required.
- Long-running commands MUST have an explicit timeout.
- Never leave a command waiting indefinitely for another process.
- When a command appears stuck, investigate CPU, memory, disk I/O, Docker state, and process state before waiting longer.

### Failure Handling

- Fail fast when a required command fails.
- Do not hide errors with `2>/dev/null` unless there is a specific reason.
- Never convert a failed operation into an indefinite wait.
- Do not retry a failed command more than once without identifying why it failed.