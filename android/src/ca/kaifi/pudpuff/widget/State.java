package ca.kaifi.pudpuff.widget;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

/**
 * What the widget shows: the last answer of the server, plus the taps it has not received yet.
 * Pure (no Android call), so it can be tested alone.
 */
final class State {
    static final long UNDO_MS = 5 * 60000L;
    static final long DOUBLE_TAP_MS = 3000L;

    /** Last answer of the server, or null. */
    JSONObject server;
    /** Events to send, oldest first: {type, uuid, ts}. */
    JSONArray queue = new JSONArray();
    /** Last tap on this widget. */
    String tapUuid = "";
    long tapTs;

    int smoked;
    /** -1: not known (nothing received yet, or a new day has started since). */
    int allowed = -1;
    /** Time of the last cigarette, 0 if none. */
    long last;

    void compute(long now) {
        long start = server == null ? 0 : server.optLong("debut_ts");
        long end = server == null ? 0 : server.optLong("fin_ts");
        boolean sameDay = server != null && now < end;
        smoked = sameDay ? server.optInt("fumees") : 0;
        allowed = sameDay ? server.optInt("permises") : -1;
        if (!sameDay) start = end;
        JSONArray cigs = new JSONArray();
        JSONArray known = server == null ? null : server.optJSONArray("dernieres");
        for (int i = 0; known != null && i < known.length(); i++) cigs.put(known.optJSONObject(i));
        for (int i = 0; i < queue.length(); i++) {
            JSONObject ev = queue.optJSONObject(i);
            int at = indexOf(cigs, ev.optString("uuid"));
            if ("cigarette".equals(ev.optString("type"))) {
                if (at >= 0) continue; // received, but its answer got lost
                cigs.put(ev);
                if (ev.optLong("ts") >= start) smoked++;
            } else if (at >= 0) {
                if (cigs.optJSONObject(at).optLong("ts") >= start) smoked--;
                cigs.remove(at);
            }
        }
        smoked = Math.max(0, smoked);
        last = 0;
        for (int i = 0; i < cigs.length(); i++) last = Math.max(last, cigs.optJSONObject(i).optLong("ts"));
    }

    private static int indexOf(JSONArray cigs, String uuid) {
        for (int i = 0; i < cigs.length(); i++) if (uuid.equals(cigs.optJSONObject(i).optString("uuid"))) return i;
        return -1;
    }

    /** A tap on "J'en ai fumé une". False: a double tap, ignored. */
    boolean smoke(String uuid, long now) {
        if (now >= tapTs && now - tapTs < DOUBLE_TAP_MS) return false;
        add("cigarette", uuid, now);
        tapUuid = uuid;
        tapTs = now;
        return true;
    }

    boolean canUndo(long now) {
        return !tapUuid.isEmpty() && now >= tapTs && now - tapTs < UNDO_MS;
    }

    /** Right after the tap, a second touch at the same place could land on "Annuler": ignored too. */
    boolean undo(long now) {
        if (!canUndo(now) || now - tapTs < 1000) return false;
        add("annuler", tapUuid, now);
        tapUuid = "";
        tapTs = 0;
        return true;
    }

    private void add(String type, String uuid, long ts) {
        try {
            queue.put(new JSONObject().put("type", type).put("uuid", uuid).put("ts", ts));
        } catch (JSONException e) {
            throw new IllegalStateException(e);
        }
    }

    /** Over a day: "1 j 5 h". Under, the widget shows a running clock. */
    static String longDuration(long ms) {
        long h = ms / 3600000L;
        return h / 24 + " j " + h % 24 + " h";
    }
}
