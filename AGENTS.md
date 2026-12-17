# Working on ITC Abilities MCP

- For setup, client compatibility and administrator workflows, start with [README.md](README.md).
- To add a tool, change its permissions or debug discovery, follow [the extension guide](docs/extend.md). Keep provider-specific behavior in the provider. WordPress capabilities and MCP grants must both allow the action.
- For access changes, trace effective role and user policy in `includes/class-ability-access.php` and request enforcement in `includes/class-connection-policy.php`. For vulnerability reporting, follow [SECURITY.md](SECURITY.md).
- Run `composer test` and `php -l` on changed PHP files. Exercise registration and capability checks on the existing authorized WordPress test site. Report which client paths were actually verified.

- Derive permission hints only from capabilities declared by the registered ability. Omit the hint when unavailable. Never infer permissions from plugin names, versions, callback implementations or tool IDs.
