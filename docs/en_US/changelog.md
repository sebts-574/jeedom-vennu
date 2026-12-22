# Vennu plugin changelog

# 0.2.0 (2026-12-22)

- Calendar: “event templates” (name, calendar, rooms, lead time, end, colours, start and end actions). The plugin creates, moves or deletes events in the Calendar plugin on its own, from Vennu bookings; a device shared by several rooms waits for the end of the last booking; actions changed by hand in an event are kept.
- Reads Vennu every minute (instead of every 5 minutes): a booking shows up in the Calendar within a minute.
- With Vennu 2.4.2, bookings for the next two months are read (48 hours before).

# 0.1.0 (2026-12-21)

- First version: venue key, connection test, automatic creation of devices (venue and rooms), reads Vennu every 5 minutes, recalculates values every minute.
