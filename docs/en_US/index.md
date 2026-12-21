# Vennu plugin for Jeedom

This plugin connects Jeedom to [Vennu](https://vennu.app), the room booking site. Each room of a Vennu venue becomes a Jeedom device that tells whether the room is booked and in how many minutes the next booking starts.

The plugin does not control any appliance. You write your own scenarios, for example: “if the next booking of the main hall starts in less than 90 minutes, turn on the heat pump”.

## What Vennu sends

Only the venue's rooms (name and ID) and the times of **confirmed** bookings that are in progress or start within the **next 48 hours**. No names, no email addresses, no booking titles. Bookings waiting for approval do not count.

The key only allows reading: it cannot book, cancel or see accounts.

## 1. Create the key in Vennu

1. Log in to Vennu with an owner or admin account of the venue.
2. Open the venue administration, **Settings** tab, **Home automation (Jeedom)** section.
3. Give the key a name (for example “Jeedom of the community hall”) and click **Create a key**.
4. Copy the key right away: it will not be shown again. If you lose it, revoke it and create a new one.

The list of keys shows when each key was last used, so you can see whether the box reads Vennu. **Revoke** cuts access immediately.

## 2. Install the plugin from GitHub

The plugin is not (yet) on the Jeedom Market. It is installed from its GitHub repository. The menus below are those of Jeedom 4.4; they may differ slightly in your version.

1. **Settings → System → Configuration**, **Updates/Market** tab, **GitHub** sub-tab: tick **Enable GitHub** and save (no token is needed, the repository is public).
2. **Plugins → Plugin management**, **+** button (Add a plugin), then fill in:
   - Source type: **GitHub**
   - Plugin logical ID: `vennu`
   - Repository user or organisation: `sebts-574`
   - Repository name: `jeedom-vennu`
   - Branch: `main`
3. Save, then **enable** the plugin in the plugin list.

Jeedom 4.2 or later.

## 3. Configure the plugin

On the plugin configuration page:

- **Vennu address**: `https://vennu.app` (already filled in).
- **Venue key**: the key copied in step 1 (Jeedom stores it encrypted).
- **Test connection**: shows the venue name and the number of rooms.
- **Save**, then **Synchronise rooms**: one device is created for the venue and one for each room.

Then put each device in the Jeedom object (room) of your choice.

The plugin reads Vennu **every 5 minutes** and recalculates the values **every minute** from the last schedule received. A new room is added automatically; a room renamed in Vennu is renamed in Jeedom (unless you renamed it yourself); a room deleted in Vennu is not deleted in Jeedom, it is marked “Not in Vennu”.

## 4. Commands

### Each room

| Command | Type | Value |
| --- | --- | --- |
| Booked now | binary info | 1 during a booking, otherwise 0 |
| Minutes until next booking | numeric info (min) | minutes until the next booking starts; **99999** if there is none within 48 hours |
| Next booking start | text info | for example `2026-12-22 18:00`, or `-` |
| Current booking end | text info | for example `21:00` (with the date if it is another day), or `-` |
| Minutes until end | numeric info (min) | minutes until the current booking ends; **0** if the room is free |
| Bookings left today | numeric info | today's bookings not finished yet (including the current one) |
| Refresh | action | reads Vennu right away |

Bookings that follow each other without a gap (14:00-15:00 then 15:00-16:00) count as one: “Current booking end” is then 16:00, so the heating does not stop in between.

Times are the venue's local time (Oslo time for Vennu); minutes are computed on real time, daylight saving changes included.

### The venue

| Command | Type | Value |
| --- | --- | --- |
| Vennu connection OK | binary info | 1 if the last read succeeded, otherwise 0 |
| Last successful read | text info | date and time of the box |
| Last error | text info | message of the last error, or `-` |
| Refresh | action | reads Vennu right away |

If Vennu does not answer (Internet outage, for example), the plugin keeps the last schedule received and keeps counting down; “Vennu connection OK” goes to 0. A cancelled booking disappears at the next read (5 minutes at most).

## 5. Example scenarios

In these examples the room is called “Main hall” and is in the “Community hall” object. Replace the heating commands with your own.

**Preheat 90 minutes before and heat during the booking**

- Mode: scheduled, every 5 minutes (`*/5 * * * *`).
- IF `#[Community hall][Main hall][Booked now]# == 1 OR #[Community hall][Main hall][Minutes until next booking]# < 90`
- THEN turn on the heat pump
- ELSE turn it off (or set it to frost protection)

Thanks to the 99999 value, “less than 90” is never true when no booking is planned.

**Lower the heating a little before the end**

- IF `#[Community hall][Main hall][Booked now]# == 1 AND #[Community hall][Main hall][Minutes until end]# < 20 AND #[Community hall][Main hall][Minutes until next booking]# > 60`
- THEN lower the set point

**Get notified if the box no longer reads Vennu**

- Trigger: `#[None][<venue name>][Vennu connection OK]#`
- IF `#[None][<venue name>][Vennu connection OK]# == 0` THEN send a notification.

Tip: start with a single room, and check for a few days that the values follow the Vennu schedule before connecting the heating.

## Log

The plugin log (Analysis → Logs → `vennu`) records reads in Debug mode, added rooms and errors. The key is never written to it.

## Licence

AGPL-3.0 (see the `LICENSE` file).
