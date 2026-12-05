# Entro Web

Web application for Entro, an open source, self-hosted pantry and food expiry manager.

Built with Laravel 12, Livewire, Flux and Tailwind CSS.

## Requirements

- PHP 8.2+ with the `pdo_sqlite`, `mbstring`, `openssl` and `fileinfo` extensions
- Composer 2
- Node.js 20+ and npm

## Local setup

```bash
composer run setup
composer run dev
```

`composer run setup` installs dependencies, creates `.env`, generates the app key, runs the
migrations (SQLite by default) and builds the frontend. `composer run dev` starts the web
server, queue worker, log viewer and Vite together.

## Tests

```bash
composer run test
```

## License

Copyright the Entro contributors. Licensed under the [GNU Affero General Public License v3.0 only](LICENSE).
Contributions are accepted under the [Entro CLA](CLA.md); see [CONTRIBUTING.md](CONTRIBUTING.md).
