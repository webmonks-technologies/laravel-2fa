# Contributing to Laravel 2FA

Thank you for considering contributing to the Laravel 2FA package! This document outlines the process for contributing and our expectations for contributors.

## Code of Conduct

This project adheres to a code of conduct. By participating, you are expected to uphold this code. Please report unacceptable behavior to darshan@webmonks.in.

## How Can I Contribute?

### Reporting Bugs

Before creating bug reports, please check the existing issues as you might find that the problem has already been reported. When you are creating a bug report, please include as many details as possible:

- **Use a clear and descriptive title**
- **Describe the exact steps to reproduce the problem**
- **Provide specific examples to demonstrate the steps**
- **Describe the behavior you observed and what behavior you expected**
- **Include screenshots if applicable**
- **Include Laravel version, PHP version, and package version**

### Suggesting Enhancements

Enhancement suggestions are tracked as GitHub issues. When creating an enhancement suggestion, please include:

- **Use a clear and descriptive title**
- **Provide a step-by-step description of the suggested enhancement**
- **Provide specific examples to demonstrate the steps**
- **Describe the current behavior and explain the behavior you expected**
- **Explain why this enhancement would be useful**

### Pull Requests

1. **Fork the repository** and create your branch from `main`
2. **Install dependencies** with `composer install`
3. **Make your changes** following our coding standards
4. **Add tests** for your changes
5. **Ensure all tests pass** with `composer test`
6. **Update documentation** if necessary
7. **Create a pull request** with a clear description

#### Pull Request Process

1. Ensure all tests pass and maintain 95%+ code coverage
2. Update the README.md or API documentation if needed
3. Follow the existing code style and conventions
4. Write clear, descriptive commit messages
5. Reference any related issues in your PR description

## Development Setup

### Prerequisites

- PHP 8.1 or higher
- Composer
- Laravel 10, 11, or 12
- MySQL, PostgreSQL, or SQLite for testing

### Installation

```bash
# Clone your fork
git clone https://github.com/yourusername/laravel-2fa.git
cd laravel-2fa

# Install dependencies
composer install

# Run tests to ensure everything works
composer test
```

### Running Tests

```bash
# Run all tests
composer test

# Run tests with coverage
composer test-coverage

# Run specific test file
vendor/bin/pest tests/Unit/TwoFactorAuthModelTest.php

# Run feature tests only
vendor/bin/pest tests/Feature/
```

### Code Style

This project follows PSR-12 coding standards. Please ensure your code follows these conventions:

```bash
# Check code style
composer format

# Fix code style issues
composer format-fix
```

## Coding Guidelines

### PHP Standards

- Follow PSR-12 coding standards
- Use type declarations where possible
- Write descriptive method and variable names
- Add PHPDoc comments for public methods
- Keep methods focused and single-purpose

### Testing Standards

- Write tests for all new features
- Maintain existing test coverage
- Use descriptive test names
- Test both happy path and edge cases
- Mock external dependencies

### Documentation Standards

- Update README.md for new features
- Add API documentation for public methods
- Include code examples in documentation
- Write clear, concise explanations

## Architecture Guidelines

### Adding New 2FA Methods

When adding new 2FA methods, follow this pattern:

1. **Create provider class** implementing the appropriate contract
2. **Add database fields** if needed with migration
3. **Update configuration** with new method options
4. **Write comprehensive tests** covering all scenarios
5. **Update documentation** with usage examples

### SMS Provider Guidelines

When adding new SMS providers:

1. **Extend AbstractSmsProvider** class
2. **Implement SmsProvider** contract
3. **Add provider configuration** to config file
4. **Include phone number validation** for provider requirements
5. **Write provider-specific tests** with mocking

### Security Guidelines

- **Never store secrets in plain text**
- **Use Laravel's encryption** for sensitive data
- **Validate all user input** thoroughly
- **Implement rate limiting** for all endpoints
- **Log security-relevant events**
- **Follow OWASP guidelines** for authentication

## Commit Message Guidelines

We follow the conventional commits specification:

```
type(scope): description

[optional body]

[optional footer]
```

### Types

- `feat`: New feature
- `fix`: Bug fix
- `docs`: Documentation changes
- `style`: Code style changes (formatting, etc.)
- `refactor`: Code refactoring
- `test`: Adding or updating tests
- `chore`: Maintenance tasks

### Examples

```
feat(sms): add WhatsApp provider support

Add WhatsApp Business API integration as a new SMS provider option.
Includes phone number validation and message template support.

Closes #123
```

```
fix(auth): resolve device trust expiration issue

Fixed bug where trusted devices were not properly expiring after
the configured trust period.

Fixes #456
```

## Release Process

Releases follow semantic versioning (MAJOR.MINOR.PATCH):

- **MAJOR**: Breaking changes
- **MINOR**: New features (backwards compatible)
- **PATCH**: Bug fixes (backwards compatible)

### Pre-release Checklist

- [ ] All tests pass
- [ ] Documentation is updated
- [ ] CHANGELOG.md is updated
- [ ] Version is bumped in composer.json
- [ ] Tag is created with proper version

## Community

- **GitHub Issues**: Bug reports and feature requests
- **GitHub Discussions**: General questions and community discussions
- **Security Issues**: Please report privately to maintainers

## Recognition

Contributors will be recognized in:

- **CHANGELOG.md** for significant contributions
- **README.md** contributors section
- **GitHub releases** notes

## Questions?

If you have questions about contributing, please:

1. Check the [Wiki documentation](https://github.com/webmonks-technologies/laravel-2fa/wiki)
2. Search [existing issues](https://github.com/webmonks-technologies/laravel-2fa/issues)
3. Create a new issue with the "question" label using our template
4. Join our [community discussions](https://github.com/webmonks-technologies/laravel-2fa/discussions)
5. Email us directly: darshan@webmonks.in

## Issue Templates

We have created specific issue templates to help you:

- **🐛 Bug Report**: For reporting bugs with detailed reproduction steps
- **🚀 Feature Request**: For suggesting new features or enhancements
- **❓ Question**: For asking questions about usage or implementation

Please use the appropriate template when creating issues to help us provide better support.

## Community Guidelines

- Be respectful and inclusive
- Help others when you can
- Follow our code of conduct
- Provide constructive feedback
- Test your changes thoroughly

Thank you for contributing to Laravel 2FA! 🚀