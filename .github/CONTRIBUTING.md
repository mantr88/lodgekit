# Contributing

Contributions are **welcome** and will be fully **credited**.

Please read and understand the contribution guide before creating an issue or pull request.

## Etiquette

This project is open source, and as such, the maintainers give their free time to build and maintain the source code
held within. They make the code freely available in the hope that it will be of use to other developers. It would be
extremely unfair for them to suffer abuse or anger for their hard work.

Please be considerate towards maintainers when raising issues or presenting pull requests. Let's show the
world that developers are civilized and selfless people.

It's the duty of the maintainer to ensure that all submissions to the project are of sufficient
quality to benefit the project. Many developers have different skills, strengths, and weaknesses. Respect the maintainer's decision, and do not be upset or abusive if your submission is not used.

## Viability

When requesting or submitting new features, first consider whether it might be useful to others. Open
source projects are used by many developers, who may have entirely different needs to your own. Think about
whether or not your feature is likely to be used by other users of the project.

## Procedure

Before filing an issue:

- Attempt to replicate the problem, to ensure that it wasn't a coincidental incident.
- Check to make sure your feature suggestion isn't already present within the project.
- Check the pull requests tab to ensure that the bug doesn't have a fix in progress.
- Check the pull requests tab to ensure that the feature isn't already in progress.

Before submitting a pull request:

- Check the codebase to ensure that your feature doesn't already exist.
- Check the pull requests to ensure that another person hasn't already submitted the feature or fix.

## Requirements

If the project maintainer has any additional requirements, you will find them listed here.

- **[PSR-2 Coding Standard](https://github.com/php-fig/fig-standards/blob/master/accepted/PSR-2-coding-style-guide.md)** - The easiest way to apply the conventions is to install [PHP Code Sniffer](https://pear.php.net/package/PHP_CodeSniffer).

- **Add tests!** - Your patch won't be accepted if it doesn't have tests.

- **Comments say why, not what** - Explain what the code cannot show: a constraint, a workaround, a deliberate choice. The comment must make sense on its own; put longer reasoning in `docs/adr/` and mention the ADR after the reason. Docblocks on the public API are welcome.

- **Document any change in behaviour** - Make sure the `README.md` and any other relevant documentation are kept up-to-date.

- **Consider our release cycle** - We try to follow [SemVer v2.0.0](https://semver.org/). Randomly breaking public APIs is not an option.

- **One pull request per feature** - If you want to do more than one thing, send multiple pull requests.

- **Send coherent history** - Make sure each individual commit in your pull request is meaningful. If you had to make multiple intermediate commits while developing, please [squash them](https://www.git-scm.com/book/en/v2/Git-Tools-Rewriting-History#Changing-Multiple-Commit-Messages) before submitting.

## Running the tests against MySQL and Postgres

By default `composer test` runs on in-memory SQLite. The overbooking guard (ADR-0003) must hold on every engine buyers use, so tests that depend on the database engine are tagged with the Pest group `db-sensitive` (or `concurrency` for tests that use several processes), and CI runs these groups on MySQL and Postgres as well. The rest of the suite stays on SQLite.

Pick the engine with `DB_CONNECTION` (`mysql` or `pgsql`); host and credentials come from the `DB_*` variables. Start a throwaway server and run the groups:

```bash
# MySQL
docker run -d --name lodgekit-mysql -p 3306:3306 \
  -e MYSQL_ROOT_PASSWORD=testing -e MYSQL_DATABASE=testing mysql:8.4

DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 \
DB_DATABASE=testing DB_USERNAME=root DB_PASSWORD=testing \
  vendor/bin/pest --group=db-sensitive --group=concurrency

# Postgres
docker run -d --name lodgekit-pgsql -p 5432:5432 \
  -e POSTGRES_USER=testing -e POSTGRES_PASSWORD=testing -e POSTGRES_DB=testing postgres:17

DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 \
DB_DATABASE=testing DB_USERNAME=testing DB_PASSWORD=testing \
  vendor/bin/pest --group=db-sensitive --group=concurrency
```

The PHP extensions `pdo_mysql` and `pdo_pgsql` must be installed. Drop `--group=...` to run the whole suite on that engine. Remove the containers afterwards with `docker rm -f lodgekit-mysql lodgekit-pgsql`.

When you add a test whose result depends on the engine (unique indexes, transactions, locking, deadlocks, concurrent writers), tag it:

```php
pest()->group('db-sensitive'); // or 'concurrency', at the top of the file
```

**Happy coding**!
