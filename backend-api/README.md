<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## IntelliRide vehicle photo storage

The registered vehicle disk uses local storage under storage/app/private/registered-vehicles by default. The database stores relative vehicle folder and UUID filenames; the existing API image route serves those files. No public storage symlink is required.

For container deployments, mount writable persistent storage and set REGISTERED_VEHICLES_ROOT to the absolute mounted photo directory if it differs from the default. Keep the existing vehicle folders and their filenames when moving an installation. Back up the photo directory with the database and rebuild the Laravel configuration cache after changing the setting.

Allow requests large enough for ten 2 MiB images plus multipart form overhead (for example, PHP post_max_size=24M and upload_max_filesize=2M). Check the reverse proxy limit as well. The backend Docker image configures these PHP limits. For local development with the PHP built-in server, run from backend-api:

    cd public
    php -d post_max_size=24M -d upload_max_filesize=2M -S localhost:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php

## IntelliRide SMS delivery

Production can enable SMS by setting SMS_ENABLED=true and supplying the existing SMSLenz credentials and endpoint. The default is enabled only when APP_ENV=production; the example environment explicitly disables it for local setup. Leave SMS_ENABLED=false for development, automated tests and test servers.

Apply the additive SMS delivery migration before enabling the provider. The sms_delivery_attempts_tb table stores one attempted send per booking-confirmation or rental-handover event. A transport timeout, ambiguous response or interrupted process is retained for review and must never trigger an automatic resend. The table contains record identifiers, timestamps and outcome codes, without contact digits or message contents.

Tests must use an isolated database and mock HTTP transport. The Laravel SMS regression suite uses sms.invalid and prevents unmatched requests. Manual browser QA must set SMS_ENABLED=false.

## Customer communications

See [customer communications setup and security](docs/customer-communications.md) for document generation, email configuration, verification, queue and scheduler deployment.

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
