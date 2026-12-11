# Technical Specification of the Project

The project will be built using Symfony + API Platform. Docker will be used.

## Strict Rules for PHP

- We strictly adhere to the PSR-12 standard.
- Files must always end with a single blank line.
- Entity objects are always created via a Factory. For example, `UserFactory`.
- All files related to business logic are stored in the `src/Component` folder. For example, `UserFactory` and `UserManager` are stored in the `src/Component/User` folder.
- `EntityNameManager` is used to save entities. It inherits from `AbstractManager`. Essentially, just like `UserManager`, this is an empty class containing only a phpDoc `@method` annotation.
- All functions and classes must be imported via `use`. There should be no inline fully-qualified calls like `\SomeClass()` in the code.
- Controllers must inherit from our `AbstractController` class.
- If it is necessary to retrieve a variable from `.env`, the `ParameterGetter` class must be used.
- Method names must always be verbs. If a method returns a boolean, its name must start with `is` or `has`. `has` is used to check if an element exists within an object, for example, `hasChild()`. Only in entity objects may names starting with `getIs` or `getHas` be used, because otherwise API Platform will not expose these values to the frontend.
- If you feel the urge to write a comment, it is better to extract that piece of code into a private method and call it instead. The method name itself should explain what the code does. In this way, the code must be written simply enough to be self-explanatory without comments.
- Writing phpDoc is allowed, but only where necessary—for example, in cases where PHP cannot fully type-hint what kind of collection array a method returns or accepts.
- Associative arrays are not allowed. Use objects instead of arrays.
- Only booleans may be evaluated inside an `if` statement. That is, writing `if ($user)` or `if (!$company)` is forbidden. If checking for `null` is required, write `if ($user === null)`. Only when a variable's type is boolean can it be written without a comparison operator inside `if`: `if ($isActive)`. If a method strictly returns a boolean, checking with `=== true` or `=== false` is unnecessary: `if ($company->getIsActive())`.
- A documentation file must be created for every entity in the format `/docs/file_name.md`.
- Whenever backend logic or an entity property is modified, the corresponding `.md` file in the `/docs` folder must also be updated without exception.
- Documentation is more important than code. We update the documentation first, then the code. What is written in the documentation takes precedence over what is written in the code.
- Code blocks spanning more than one line—typically `if`, `for`, `switch`, methods, classes, and generally any constructs using `{}`, as well as multi-line arrays—must have a single blank line before and after them. However, this rule takes higher priority: there must never be a blank line immediately after `{`, nor a blank line immediately before `}`.

Example of incorrect blank lines:

PHP
```php
private function findBestSplitPosition(string $content): int
{

    $maxLength = mb_strlen($content);
    $preferredLength = $maxLength - self::CHUNK_OVERLAP;

    $htmlTagPosition = $this->findLastHtmlTagPosition($content, $preferredLength);
    if ($htmlTagPosition > 0) {
        return $htmlTagPosition;
    }

    return $maxLength;

}

```

Example of correct blank lines:

PHP
```php
private function findBestSplitPosition(string $content): int
{
    $maxLength = mb_strlen($content);
    $preferredLength = $maxLength - self::CHUNK_OVERLAP;
    $htmlTagPosition = $this->findLastHtmlTagPosition($content, $preferredLength);

    if ($htmlTagPosition > 0) {
        return $htmlTagPosition;
    }

    return $maxLength;
}

```

## Soft Rules

- Wherever possible, try not to let methods exceed 10 lines. Large methods can be split into several smaller private methods.
- Adhere to SOLID principles.
- Use well-known design patterns wherever possible.

## Frontend

The frontend parts will be built using Vue.js (Vite).

The project will consist of two main frontend parts:

- `app` - Online Store for users.
- `admin` - Admin panel for the store owner.

In the frontend code as well, we strive to apply the discipline and rules outlined above to the maximum extent possible: the code must be simple, clear, organized, and easy to read even without comments.

The Docker Compose template for the frontend will be taken from [https://github.com/kadirov/api-starter-kit/blob/master/docker-compose-front.yml](https://github.com/kadirov/api-starter-kit/blob/master/docker-compose-front.yml)

