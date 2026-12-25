THE GADGET SHOP KENYA - HOW TO UPLOAD

TEST ON YOUR COMPUTER (offline)
 Unzip the folder first (right-click > Extract All), then double-click index.html.
 For admin, add #admin after index.html in the address bar. Changes save in that
 browser only. Photo import needs the site on Truehost or GitHub.

IMPORTANT: import your photos while the old website is still online at
thegadgetshopkenya.com. Do not move the domain before the import has finished.

A) TRUEHOST (recommended: admin saves directly, orders are recorded)
 1. In cPanel, make a test subdomain, e.g. new.yourdomain (do not replace the old site yet).
 2. File Manager > open that folder > Upload the zip > Extract.
    Turn on "Show hidden files" so .htaccess is there.
 3. PHP version 8.0 or newer, with curl, dom and mbstring enabled.
 4. Turn on SSL (https) for the address.
 5. Open https://your-address/#admin and sign in.
 6. Settings > Import now. Check the products and photos.
 7. Then point your main domain to the new site.

B) GITHUB PAGES
 1. Create a repository and upload all files, including the .github folder.
 2. Actions tab > "Import photos from old site" > Run workflow.
    (If it cannot push: Settings > Actions > General > Read and write permissions.)
 3. Settings > Pages > Deploy from branch > main.
 4. To save from the admin panel you need a fine-grained access token for this
    repository only, with "Contents: Read and write". Paste it in Admin > Settings.
    Never put the token into any file.
 Note: GitHub Pages has no server, so the password screen there is only a front
 door. The token is what protects your website. Orders reach WhatsApp only.

ADMIN PASSWORD: the one you chose. Change it after your first sign in (Truehost).
Keep the repository private if you can, and do not share this file publicly.
