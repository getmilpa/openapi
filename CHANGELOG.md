# Changelog

## [0.3.1](https://github.com/getmilpa/openapi/compare/v0.3.0...v0.3.1) (2026-12-26)


### Bug Fixes

* encode empty OpenAPI maps and schemas as objects ([#16](https://github.com/getmilpa/openapi/issues/16)) ([9f83108](https://github.com/getmilpa/openapi/commit/9f83108b33de10a7fba8fb1acff1e45f89219546))

## [0.3.0](https://github.com/getmilpa/openapi/compare/v0.2.1...v0.3.0) (2026-12-24)


### Features

* **http:** add opt-in OpenApiController for serving GET /openapi.json ([#12](https://github.com/getmilpa/openapi/issues/12)) ([14c214e](https://github.com/getmilpa/openapi/commit/14c214e60d8db8337fa2a5589c2c37a4b3d58055))

## [0.2.1](https://github.com/getmilpa/openapi/compare/v0.2.0...v0.2.1) (2026-12-19)

### Bug Fixes

* Run the release guard directly when Release Please creates a release and exclude the publishing run from the wait.
* Reject incomplete checks or active workflows when the release guard times out.

## [0.2.0](https://github.com/getmilpa/openapi/compare/v0.1.2...v0.2.0) (2026-12-17)

### Features

* Expose `openapi:export` and `openapi:check` through the CLI, TUI and MCP using `OpenApiSourceInterface`. ([#6](https://github.com/getmilpa/openapi/pull/6))

## [0.1.2](https://github.com/getmilpa/openapi/compare/v0.1.1...v0.1.2) (2026-12-16)


### Bug Fixes

* **openapi:** respect explicit HTTP methods and success statuses ([#4](https://github.com/getmilpa/openapi/issues/4)) ([3d3c771](https://github.com/getmilpa/openapi/commit/3d3c77153eb05b04b9b2e974af49a68425a42876))

## [0.1.1](https://github.com/getmilpa/openapi/compare/v0.1.0...v0.1.1) (2026-12-15)


### Bug Fixes

* **briefing:** include DeclaredOperation::from resolver pattern in briefing ([#2](https://github.com/getmilpa/openapi/issues/2)) ([b416128](https://github.com/getmilpa/openapi/commit/b41612858933455e1b8b9e16d67986c9f33d1161))

## 0.1.0 (2026-12-15)


### Features

* add milpa/openapi OpenAPI 3.1 synthesizer and contract drift checker ([2b87dcb](https://github.com/getmilpa/openapi/commit/2b87dcbedde90726f2cb8fac924d63bb1312984c))
