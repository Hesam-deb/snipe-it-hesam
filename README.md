# Snipe Scan

An Android app for managing assets in [Snipe-IT](https://snipeitapp.com) by scanning their labels, on a PDA with a scan key or on any phone with a camera. It talks to Snipe-IT's API and does not show the website. English and Persian.

| First screen | One asset | Add many | Choose several |
|---|---|---|---|
| ![First screen](docs/home.png) | ![One asset](docs/asset.png) | ![Add many](docs/add-many.png) | ![Choose several](docs/choose.png) |

| What changed | List of assets | Dark mode | Legacy theme |
|---|---|---|---|
| ![What changed](docs/history.png) | ![List of assets](docs/assets.png) | ![Dark mode](docs/home-dark.png) | ![Legacy theme](docs/legacy.png) |

## What it does

**Scanning**
- Scan a label on any screen to open the asset. The asset tag, the serial and Snipe-IT's own QR codes all work.
- A label of another Snipe-IT server is refused, because the same number is a different asset there.
- If no asset has the code, the app says whether it looks like an asset tag or a serial, and offers to add it.
- Support links of a manufacturer that end in the serial, such as `https://qs.asus.com/<serial>`, count as the serial.

**Assets**
- Check out, check in and audit one asset, or many in a row.
- Add and edit assets, with custom fields, purchase details and a photo. Dates can be typed as Jalali or Gregorian, or picked from a calendar.
- An asset somebody has shows as "Deployed", with its location next to it. Labels that say more, such as "Needs repair", stay.
- Press an entry in the history to see what changed, with the old and the new value.
- Open the handover form inside the app, on Snipe-IT versions that have it.

**Many at once**
- **Add many:** fill in the model, status and other details once, then scan the tag and the serial of each device. Nothing is saved before you check the list, and the list survives closing the app. A serial that another asset has is refused.
- **Edit many:** the same change on every asset in a list, for example a new status or location.
- Check out, check in and audit by scanning, or tick assets in the list first.
- Paste a list of tags or serials, or lines from a CSV file with the tag and the serial.

**Reading from photos**
- Pick photos from the gallery. The app reads every label in them and shows the assets it found. Nothing is saved until you confirm.
- Assets found can be checked out, checked in, audited or edited together. New devices go to **Add many**, one device per photo.
- Small or blurred codes get a second, closer look.
- In the add form, a photo that shows the tag and the serial fills both fields.

**The rest**
- Look up people, accessories, consumables, components, licences and recent activity. Accessories and consumables can also be checked out.
- The app takes its name and colour from your Snipe-IT. Light, dark or automatic.
- **Settings > Dates:** as on the website, Jalali, Gregorian or both.
- **Settings > Theme > Legacy:** the plain look of the first versions, with the same functions.

## Install

You need Android 9 or newer. Build the app (see below), then copy the APK to the device and open it, or use a cable:

```bash
adb install -r app/build/outputs/apk/release/app-release.apk
```

## Sign in

Enter the address of your Snipe-IT, then choose one:

- **Password:** the username and password of the website. LDAP accounts and two-factor codes work too. The app creates its own API token, so your account needs the permission to create API keys.
- **API token:** make one on the website under your name > API keys.

Signing out cancels the token. Use an `https://` address if you can: without it, the password travels unencrypted, and the app says so.

## PDA or phone

Choose it under **Settings > This device is a**:

| | Scan key | Camera |
|---|---|---|
| **PDA** | yes | yes |
| **Phone** | no | yes |

The scan key works on Point Mobile devices (tested on a PM84). While the app is open it receives the scans, and when you leave, the scanner goes back to its old setting.

## Limits

- Only Point Mobile scan keys are supported. Other PDAs use the camera.
- Components and licences can only be viewed. Accessories and consumables cannot be edited.
- No maintenance records.
- **Add many** needs an asset tag for every device; it does not number them itself.
- **Edit many** cannot empty a field, and custom fields appear only if all assets have the same model or you choose one.
- Telling a tag from a serial is a guess, made from the newest 300 assets on your server. Unusual tags can be taken for serials, so the app always offers both.
- The site colour is read if it is written as `#rgb`, `#rrggbb` or `rgb()`. Otherwise the app keeps its own blue.

## Build

You need JDK 21 and the Android SDK (platform 35).

```bash
./gradlew testDebugUnitTest assembleRelease
```

The release is signed with the debug key of the computer that builds it. An APK from another computer cannot update an installed app; uninstall the old one first.

| File | What is in it |
|---|---|
| `Api.kt` | the API, sign-in, reading codes and dates |
| `App.kt` | what the screens share, and moving between them |
| `Look.kt` | colours, the header and the legacy theme |
| `Dates.kt` | Jalali and Gregorian dates, and the calendar |
| `Parts.kt` | pieces used on many screens |
| `Screens.kt`, `Stock.kt`, `Photos.kt`, `Document.kt` | the screens |
| `Many.kt` | adding and editing many assets, pasted lists |
| `PdaScanner.java` | the scan key |

## Made with

[ZXing Android Embedded](https://github.com/journeyapps/zxing-android-embedded), [zxing-cpp](https://github.com/zxing-cpp/zxing-cpp) and the [Vazirmatn](https://github.com/rastikerdar/vazirmatn) font ([licence](docs/Vazirmatn-OFL.txt)). Not an official Snipe-IT app.
