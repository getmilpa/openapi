# Changelog

## [0.1.0](https://github.com/getmilpa/openapi/compare/v0.2.1...v0.1.0) (2026-12-19)


### Features

* add milpa/openapi OpenAPI 3.1 synthesizer and contract drift checker ([2b87dcb](https://github.com/getmilpa/openapi/commit/2b87dcbedde90726f2cb8fac924d63bb1312984c))
* add native openapi:export and openapi:check operations ([#6](https://github.com/getmilpa/openapi/issues/6)) ([37e67df](https://github.com/getmilpa/openapi/commit/37e67dfbe67a5bad27061ef133780b0612944d53))


### Bug Fixes

* **briefing:** include DeclaredOperation::from resolver pattern in briefing ([#2](https://github.com/getmilpa/openapi/issues/2)) ([b416128](https://github.com/getmilpa/openapi/commit/b41612858933455e1b8b9e16d67986c9f33d1161))
* **openapi:** respect explicit HTTP methods and success statuses ([#4](https://github.com/getmilpa/openapi/issues/4)) ([3d3c771](https://github.com/getmilpa/openapi/commit/3d3c77153eb05b04b9b2e974af49a68425a42876))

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
