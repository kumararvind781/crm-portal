# Unire CRM – Company / Client Lifecycle Update

## New pages
- `modules/existing_companies.php`: companies whose status is `Existing` or `Old`.
- `modules/existing_clients.php`: current contacts linked to those companies.
- Sidebar now includes Existing Companies and Existing Clients.

## Company status options
- In Process
- Existing
- Old
- Inactive
- Hold

The normal Company Master list and Interactions list exclude companies/contacts with company status `Existing` or `Old`.

## Automatic movement rules
The lists are derived from the current `companies.status` and `clients.company_id`; records are not physically moved or duplicated.
- Changing a company status to Existing or Old immediately includes the company and its currently linked contacts in the two Existing pages.
- Changing it to In Process, Inactive or Hold removes the company/contacts from the Existing pages; contacts appear again under Interactions.
- Adding a new contact to an Existing/Old company automatically places that contact in Existing Clients.
- Changing a contact's company automatically changes which list displays it. The existing client edit workflow retains the previous company in `client_old_companies`.
- Communication, follow-up and interaction history remains attached to the same client record and is not deleted.

## Database migration
Run `DBupdate_Files/20261208_company_client_lifecycle.sql` against the CRM database after taking a backup.

Legacy company statuses `Active` and `Pending` are normalized to `In Process`. Client contact statuses are not changed.

## Important business-rule note
This implementation does not automatically mark a company Inactive when one contact leaves it, because a company may have multiple contacts and other ongoing relationships. Set the company status manually when the company relationship itself changes.
