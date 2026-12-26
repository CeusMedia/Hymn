## Details

Without arguments, all outdated modules are updated and modules of the Hymn file not installed yet
are installed. See [Updating modules](../guide/modules.md#updating-modules).

```sh
hymn app-update --dry                      # read-only plan
hymn app-update                            # show plan and ask before applying
hymn app-update --yes                      # apply the displayed plan without prompting
hymn app-update --format=json              # print a structured plan only
hymn app-update --format=json --yes        # print the plan and apply it
hymn app-update UI_Bootstrap -f            # plan a reinstall, even if not outdated
```

The plan lists module versions, dependency changes, target files, configuration keys, SQL script versions,
and detected blockers. Configuration values and SQL contents are deliberately omitted.
When `--yes` is used with `--format=json`, the output also reports success, application status, and errors per module.

!!! warning
    SQL migrations are listed but cannot be validated for reversibility by the plan. Dump the database before
    applying updates: `hymn database-dump`.
