# Vennu plugin for Jeedom

This plugin connects Jeedom to [Vennu](https://vennu.app), the room booking site. Each room of a Vennu venue becomes a Jeedom device that tells whether the room is booked and in how many minutes the next booking starts.

The plugin does not control any appliance itself. Two ways to use it:

- with the Jeedom **Calendar** (Agenda) plugin: you set up “event templates” once (name, rooms, your start and end actions) and the plugin creates an event in the Calendar for each booking on its own (section 5);
- with your own **scenarios**, for example: “if the next booking of the main hall starts in less than 90 minutes, turn on the heat pump” (section 6).

## What Vennu sends

Only the venue's rooms (name and ID) and the times of **confirmed** bookings that are in progress or start within the **next two months** (48 hours with Vennu 2.4.1 and earlier). No names, no email addresses, no booking titles. Bookings waiting for approval do not count.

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

The plugin reads Vennu and recalculates the values **every minute**. If Vennu does not answer, the last schedule received is still used. A new room is added automatically; a room renamed in Vennu is renamed in Jeedom (unless you renamed it yourself); a room deleted in Vennu is not deleted in Jeedom, it is marked “Not in Vennu”.

## 4. Commands

### Each room

| Command | Type | Value |
| --- | --- | --- |
| Booked now | binary info | 1 during a booking, otherwise 0 |
| Minutes until next booking | numeric info (min) | minutes until the next booking starts; **99999** if there is none in the period read |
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

If Vennu does not answer (Internet outage, for example), the plugin keeps the last schedule received and keeps counting down; “Vennu connection OK” goes to 0. A cancelled booking disappears at the next read (one minute at most).

## 5. Calendar: events created automatically

The Jeedom **Calendar** plugin (`calendar`, “Agenda” in French) must be installed and enabled, with at least one calendar (Jeedom 4.4.12 or later, like the Calendar plugin).

### Event templates

An **event template** is set up only once. On the plugin page, click **Event templates (Calendar)**, then **Add a template**:

- **Event name**: the name shown in the Calendar, for example `STUDIO` or `BLDG 1 Corridor`.
- **Calendar**: the calendar to put the events in.
- **Rooms**: the Vennu room or rooms concerned. With Vennu 2.4.3 or later, rooms are grouped by building, and you can tick a whole building: all its rooms are concerned, including rooms added to the building later in Vennu.
- **Start … minutes before the start of the booking**: the lead time, for example 120 to preheat two hours before.
- **End … minutes after the end**: 0 to end with the booking, a negative number to end before (for example -15).
- **Colours** and **Hide on the widget**: as in the Calendar.
- **A single event per day** (checkbox): all the bookings of a day give a single event, from the start of the first to the end of the last, even with a gap in between. Without it, each booking has its own event (overlapping or back-to-back bookings are grouped).
- **Start actions** and **End actions**: your commands, chosen with the button on the right of each line, for example `#[Building 5][Studio][Comfort]#` at the start and `#[Building 5][Studio][Away]#` at the end. In summer, just change these actions (cool instead of heat).
- **End actions if there is another booking the same day or the next day** (optional): for example `Eco`, so the room does not cool down too much.
- **End actions if there is no booking for … days** (optional): for example `Frost protection` after 3 days without a booking. Empty number of days: never.

The plugin picks the right end actions on its own from the template's next bookings, and corrects them if a booking is added or cancelled in the meantime. An empty list is replaced by the ordinary end actions. Vennu sends two months of bookings: beyond that, the plugin cannot know whether there will be a booking and uses the ordinary end actions.

**With the Thermostat plugin** (Smart start option): set a lead time of **0** and a thermostat mode (Comfort…) as start action. The thermostat finds the event in the Calendar itself and starts heating in time, from the room and outdoor temperatures. Keep a lead time for devices that do not anticipate on their own (ventilation, gate…).

When a booking is cancelled or moved, the plugin also clears the early start the thermostat had scheduled for it, then has it work out the next one: the thermostat no longer heats for a cancelled booking, even when no other event follows. If early heating has already started, the plugin runs the event's end actions (for example Away), unless the thermostat mode was changed by hand in the meantime or another running event uses the same mode. With no end actions in the template, it runs nothing.

Click **Save**: events are created right away for the bookings already known, then kept up to date at each read of Vennu (every minute). The event list on the Calendar page only updates when you reload the page; the Calendar widget updates by itself. **The Calendar runs your actions**, exactly as for an event created by hand; the plugin only places the events at the right times.

A room can have several templates (for example one for heating the room and one for the ventilation, with different lead times).

### Device shared by several rooms

A corridor, a ventilation unit or a gate can serve several rooms. Tick all these rooms in **the same template**: when their bookings overlap or follow each other, the plugin creates only one event, which ends at the end of the **last** booking. Example: BLDG 1 booked from 12:00 to 14:00, translation booth from 13:00 to 16:00, same corridor → a single “Corridor” event from 12:00 to 16:00, and the corridor is only turned off at 16:00.

Likewise, two bookings of a room that touch once the lead time is applied give a single event (the heating is not turned off in between).

### When a booking changes

- Booking **moved** in Vennu: the event is moved.
- Booking **cancelled**: the event is deleted. If it had already started, its end actions are run first.
- You change the **actions** (or the name, the colours) of an event by hand in the Calendar: the plugin **keeps your change** for that event; its times still follow the booking. Other events still follow the template.
- You change the **template**: upcoming events that you have not changed by hand get the new actions.
- You delete or disable a template: its upcoming events are deleted.
- **Past** events are never touched: they stay in the Calendar.

If Vennu does not answer, events stay as they are until the next successful read.

Events created by the plugin are ordinary Calendar events (without repetition). Do not copy them by hand: change the template instead.

## 6. Example scenarios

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

The plugin log (Analysis → Logs → `vennu`) records reads in Debug mode, added rooms, Calendar events created, moved or deleted, and errors. The key is never written to it.

## Licence

AGPL-3.0 (see the `LICENSE` file).
