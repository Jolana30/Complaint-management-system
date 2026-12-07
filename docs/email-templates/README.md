# Supabase Auth email templates

These are the emails Supabase itself sends: account invitations, password resets and the
like. Case updates are sent by our own code (`src/Notifications/`), not by Supabase.

They use the same layout as the case update emails. To change the wording, edit
`scripts/build_auth_email_templates.php`, then run `php scripts/build_auth_email_templates.php`
to rebuild these files.

## How to install them

Supabase Dashboard → the ambo-cms project → **Authentication → Emails → Templates**.
For each template: paste the **Subject**, switch the body to source/HTML, paste the whole
file, and **Save**.

| Supabase template | Subject | File |
| :--- | :--- | :--- |
| Invite user | Your Ambo University Complaint Management System account | `invite.html` |
| Reset password | Reset your Ambo CMS password | `reset_password.html` |
| Confirm signup | Confirm your email for Ambo CMS | `confirm_signup.html` |
| Magic link | Your Ambo CMS sign-in link | `magic_link.html` |
| Change email address | Confirm your new email for Ambo CMS | `change_email.html` |
| Reauthentication | Your Ambo CMS confirmation code | `reauthentication.html` |

Leave the `{{ .ConfirmationURL }}`, `{{ .Email }}`, `{{ .NewEmail }}` and `{{ .Token }}`
placeholders as they are: Supabase fills them in.

## Before these links are useful

The invitation and reset links open the site at the Site URL set in
**Authentication → URL Configuration** (`https://ambo-cms.vercel.app`). The sign-in page is
still the demo one, so it does not yet read the link and let the person set a password.
That page has to be built when real sign-in replaces the demo.
