# Vennu plugin changelog

# 0.4.1 (testing)

- Thermostat (Smart start): when a booking is cancelled or moved, the early start the thermostat scheduled for it is cleared, even when no other event follows; if early heating has already started, the event's end actions are run.

# 0.4.0 (2026-12-23)

- Buildings (with Vennu 2.4.3 or later): in an event template, rooms are grouped by building and a whole building can be ticked; a room added to the building later follows automatically.

# 0.3.0 (2026-12-22)

- Event templates: “A single event per day” checkbox (from the first to the last booking of the day).
- End that adapts to what comes next: end actions if there is another booking the same day or the next day (for example Eco), and after a number of days without a booking (for example Frost protection); otherwise, ordinary end actions (for example Away).

# 0.2.0 (2026-12-22)

- Calendar: “event templates” (name, calendar, rooms, lead time, end, colours, start and end actions). The plugin creates, moves or deletes events in the Calendar plugin on its own, from Vennu bookings; a device shared by several rooms waits for the end of the last booking; actions changed by hand in an event are kept.
- Reads Vennu every minute (instead of every 5 minutes): a booking shows up in the Calendar within a minute.
- With Vennu 2.4.2, bookings for the next two months are read (48 hours before).

# 0.1.0 (2026-12-21)

- First version: venue key, connection test, automatic creation of devices (venue and rooms), reads Vennu every 5 minutes, recalculates values every minute.
