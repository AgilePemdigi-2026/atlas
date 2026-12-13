<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Docker

One stack serves both environments; Compose automatically layers `compose.override.yaml` over `compose.yaml` when both are present.

```bash
# Production: compose.yaml (pgsql via DB_URL, built Vite assets, no bind mounts)
docker compose up --build -d

# Local: compose.yaml + compose.override.yaml (SQLite, bind mounts, debug on)
docker compose up --build
```

Production reads its configuration from a root `.env` next to `compose.yaml`: `APP_KEY`, `APP_URL`, `DB_URL`, `SERVICE_API_KEY`, `KENARI_API_KEY`, and the `GOOGLE_*` OAuth values. Local configuration comes from `web/.env`, which the override mounts read-only; variables the override leaves unset (`APP_KEY`, `GENERATOR_SERVICE_KEY`, …) fall back to it instead of the container environment.

Locally the app is at <http://127.0.0.1:8000> and the generator at <http://127.0.0.1:18001>. In production both services only `expose` their ports to the Compose network, so put a reverse proxy in front of `web:8000`.

Compose starts the `worker` service for Console test runs after the web and
generator services become healthy. Outside Compose, start it alongside the
web app with `php artisan queue:work script-runs` and enable `pcntl` in
the worker's PHP CLI.

`GENERATOR_SCENARIO_TIMEOUT` (seconds, default `30`) bounds the advisory `POST /v1/scenario-urls` call made when a story is saved. It is deliberately far below `GENERATOR_SERVICE_TIMEOUT` (`180`) so slow inference never blocks the save — on timeout the existing scenario table is left unchanged. Set it in the root `.env` for production or in `web/.env` locally.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
