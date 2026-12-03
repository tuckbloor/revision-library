# Revision Library

A private document library for staff. Open Word, Excel, OpenDocument, and PDF files in a desktop editor, save changes to the same library file, and let administrators manage access and earlier revisions.

- [Staff guide](#staff-guide)
- [Administrator guide](#administrator-guide)
- [Run the app on Windows](#run-the-app-on-windows)
- [Backups and recovery](#backups-and-recovery)

The screenshots use a demo library and demo accounts.

## Staff guide

### Sign in

Open the library address supplied by your administrator. Sign in with your account email and password. On a fresh installation, the first registered account becomes administrator. Subsequent accounts need an administrator to assign a document role. Use **Forgot your password?** if you need a reset link. Delivery depends on the server’s mail configuration.

![Revision Library sign-in screen](docs/screenshots/sign-in.png)

### Find and open a file

Use the search box to find a file by name. The file-type filters narrow the results to Word, Excel, PDF, ODT, or ODS. Switch between **Table** and **Grid** at any time. Use the page controls at the bottom to browse more results.

Each entry shows the current version. Select **Details** to see the available actions and last saver. For a PDF, **Preview PDF** opens it in your browser.

![Document library in table view with search, file type filters, and version numbers](docs/screenshots/library-table.png)

![Document library in grid view](docs/screenshots/library-grid.png)

### Edit in place and save back

1. Click **Open** beside the file or **Open editor** in Details. The library uses your saved desktop editor preference. On a staff PC, the launcher must be installed and configured for your internal HTTPS address. Accept the browser prompt to launch the desktop app if it appears.
2. Edit the document in the desktop editor. Reader accounts can open files in read-only mode. Staff with edit access can save changes.
3. Press **Ctrl+S** or use **Save**. Keep the file open from the library so the editor saves back to the same filename and format. With the Revision Library LibreOffice launcher, this also applies to PDFs opened in Draw.
4. Return to the library to see the latest version and last saver. The file remains a single entry. The previous version is kept.

There is no manual download, local save location, or re-upload in this workflow. **Unsaved changes stay in your editor.** They do not become a library version until you save. An unchanged save does not create another revision. If the editor reports a save failure, leave your changes open. An older editing session cannot overwrite a newer revision.

![File details showing the current version, last saver, and Open editor](docs/screenshots/file-details.png)

### Choose your default editor

Open **Default editor** in the top navigation. Choose **LibreOffice** or **Microsoft Office**, then select **Save default**. Office must be installed for the Word and Excel option to work. PDFs open in LibreOffice Draw, and ODT and ODS files use LibreOffice.

![Default editor settings with LibreOffice and Microsoft Office choices](docs/screenshots/default-editor.png)

### Add a file

Editors and administrators can use **Add file**. Drop a file into the dialog or browse for it. Change the display name if needed, then choose **Add to library**. The upload becomes **version 1**. If the name already exists, choose a different name. The app protects the existing file from being overwritten by an upload.

The Windows startup script allows uploads up to **16 MiB**. The dialog displays the actual limit for the running server. Administrators can choose **Restrict access** before adding a file.

## Administrator guide

### Manage files

Open **Administration**, search for a document, then select it. Its current version appears in the file list and selected-file panel. The file URL follows the pattern `/admin/documents/6`. Staff can see the current version in the library. The history, download, restore, rename, and sharing controls are reserved for administrators.

![Administration with a selected file and its version history](docs/screenshots/administration.png)

### Rename a file or change who can access it

- To rename, enter the new filename, keep the original extension, and select **Save file settings**. Existing revisions stay with the same file. Close the desktop editor first if the file is locked.
- Enable **Restrict to staff with an individual grant** when access should be limited to administrators and specifically approved staff.
- Under **Individual access**, enter the staff email, choose a permission, and save it. Use **Read only**, **Read and edit**, or **No access** as appropriate. **Use role default** removes the individual exception. On a restricted file, removing an individual grant removes access for that staff member.
- Administrators have access to all files. A staff account must have a document role before it can receive an individual grant.

![File permissions and staff administration, including roles and WebDAV keys](docs/screenshots/file-permissions.png)

### Download or restore an earlier revision

In **Version history**, select **Download** to retrieve the exact saved copy. To make an earlier revision current, select **Restore** beside it and confirm **Restore as new version**.

For example, restoring version 2 when version 3 is current creates version 4 from the contents of version 2. Versions 2 and 3 remain in history. The new entry records who restored it and which version was used. Close the editor before restoring a locked file.

### Staff roles and WebDAV keys

In **Staff and WebDAV access**, assign the account a role and select **Save role**.

| Role          | What the person can do                                                                                  |
| ------------- | ------------------------------------------------------------------------------------------------------- |
| Administrator | Manage files, staff roles, access keys, sharing, history, and restores.                                 |
| Editor        | Add files and edit shared files where their permissions allow.                                          |
| Read-only     | Open files where their permissions allow. An administrator can grant edit access to an individual file. |
| No access     | Sign in and request a role. Library files stay private.                                                 |

For manual WebDAV connections, select **Issue key** and give the key to the intended staff member through an approved private channel. The key is shown once, and issuing another replaces it. **Revoke key** ends manual WebDAV access for that key. The normal browser **Open** workflow uses the signed-in account and a short-lived, file-specific editor link.

The app protects the last administrator from deletion or removal of the admin role.

## Run the app on Windows

Use PHP 8.5, Composer, Node.js, and npm. Enable PHP’s SQLite and ZIP extensions. LibreOffice is required for the LibreOffice desktop workflow. Install Microsoft Office on a workstation only if staff choose that editor.

From a new checkout:

```powershell
composer setup
```

Start the app on port **8013**. Open two PowerShell windows in the repository root:

```powershell
.\scripts\start-local-server.ps1
```

```powershell
.\scripts\work-desktop-editor.ps1
```

Open [the local library](http://localhost:8013/). To develop the frontend with hot reload, run `npm run dev` in a third terminal. The Vite dev server uses port **5175**.

To populate a development copy with 100 sample documents, run:

```powershell
php artisan db:seed --class=SampleDocumentSeeder
```

### Internal HTTPS and staff PCs

`Caddyfile` provides an HTTPS reverse proxy to the local Laravel process. By default, it listens on loopback. For staff access, configure an internal hostname and the appropriate LAN bind address, then use a certificate trusted by each staff PC. Serve built frontend assets through the HTTPS gateway.

Copy the launcher files from `scripts/` to a stable folder on the staff PC and register its approved HTTPS origin. Substitute the actual internal address and port:

```powershell
.\install-document-launcher.ps1 -Gateway 'https://documents.internal'
```

Keep `install-document-launcher.ps1`, `open-document.ps1`, and `open-libreoffice-editor.py` together. Use the same gateway origin in the browser and in the launcher setup. The launcher opens the editor on the staff PC. The final staff-PC check is to open and save a test file as an editor, then confirm that a read-only account cannot save.

For a manual WebDAV connection, use the library’s `/dav/` address with your account email and WebDAV key. A regular portal login is used for the browser’s **Open** action.

## Backups and recovery

The SQLite database is the source of truth for file contents, accounts, permissions, and revision history. The app also writes file copies under `storage/app/private/documents/versions/<document-id>/v<version>/`.

Run a backup manually:

```powershell
php artisan documents:backup
```

A completed backup in `storage/app/private/backups/` contains a verified SQLite snapshot, a copy of each revision, and a checksum manifest. The host’s Windows Task Scheduler can run this command nightly. Test recovery in a separate instance first and verify both file history and staff access there. Keep a backup off the server PC and store deployment credentials separately.

### What belongs in GitHub

Commit the source, migrations, launcher scripts, this README, and its demo screenshots. Keep real documents, the SQLite database, private storage, backups, and the live `.env` outside Git. Use `.env.example` as the configuration template.
