# Drafts with a preview address

With `status: "draft"` `leitvia/compose-page` keeps a new page unpublished, whatever the autonomy allows, and the result holds `preview_url`: an address that shows the draft as visitors will see it, without a login, for 24 hours. Send it to the person who decides; it publishes nothing. Publish later with `leitvia/update-content` and `status: "publish"`. `leitvia/create-content` and `leitvia/update-content` return `preview_url` for every post they leave as draft, pending or scheduled.

Where the host lets the agent decide (filter `leitvia_studio_agent_decides`, as on managed hosting), each change is applied at once: `mode` is `live`, the notice names the package for `leitvia/rollback`, and `leitvia/apply-package` and `leitvia/rollback` work for your own packages, fonts included. Elsewhere the change waits in the Inbox. Trust `mode` and `notice` of the result, never the level alone.
