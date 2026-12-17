# Default server checks for 1.2.0

Run tests/adapter-limits-live.php under the isolated transaction harness on the designated single site and staging shop. Test a role that can create and edit draft pages. Check that the selected user can narrow the role selection and that removing the role selection takes effect immediately.

On staging, WooCommerce registers its own tools. Verify they appear in Overview, Roles and Users without becoming ITC sign-in grants. Block one tool, verify discovery and inspection, then remove the block. Under strict role limits they must stay absent from discovery. A selection left by the earlier prototype must never allow inspection or execution of those tools. Test rejected requests without retrieving order data. Keep ITC OAuth grants separate.

With both site blocks and role limits disabled or ITC deactivated, the Adapter's independent server returns to its own policy. Check the underlying WordPress account before removing restrictions.

## Settings warnings


The default server limits screen compares declared minimum capabilities with the selected role or user when WordPress provides get_required_capabilities() (7.2+). Role checks describe that role alone. Additional roles, individual capabilities and provider checks can change the outcome. If a tool declares no minimum capabilities, the screen shows no hint. This also applies to the connector’s own tools. A missing hint does not imply access. No provider permission or execution callback is invoked to guess the result. A checkbox saves a policy selection only.
