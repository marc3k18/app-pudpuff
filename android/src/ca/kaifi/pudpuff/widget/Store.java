package ca.kaifi.pudpuff.widget;

import android.content.Context;
import android.content.SharedPreferences;
import android.net.Uri;
import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

/** Saved state and exchanges with the server. Every change of the saved state goes through the class lock. */
final class Store {
    static final int OK = 0, OFFLINE = 1, UNLINKED = 2;
    private static final Object NETWORK = new Object();

    private Store() {}

    static SharedPreferences prefs(Context c) {
        return c.getSharedPreferences("widget", Context.MODE_PRIVATE);
    }

    static boolean linked(Context c) {
        return !prefs(c).getString("cle", "").isEmpty();
    }

    static synchronized State load(Context c) {
        SharedPreferences p = prefs(c);
        State s = new State();
        try {
            String server = p.getString("serveur", "");
            s.server = server.isEmpty() ? null : new JSONObject(server);
            s.queue = new JSONArray(p.getString("file", "[]"));
        } catch (JSONException e) {
            throw new IllegalStateException(e);
        }
        s.tapUuid = p.getString("tap_uuid", "");
        s.tapTs = p.getLong("tap_ts", 0);
        return s;
    }

    static synchronized boolean smoke(Context c, long now) {
        State s = load(c);
        return linked(c) && s.smoke(java.util.UUID.randomUUID().toString(), now) && saveTap(c, s);
    }

    static synchronized boolean undo(Context c, long now) {
        State s = load(c);
        return s.undo(now) && saveTap(c, s);
    }

    private static boolean saveTap(Context c, State s) {
        // commit, not apply: the process can die right after the tap
        return prefs(c).edit().putString("file", s.queue.toString()).putString("tap_uuid", s.tapUuid).putLong("tap_ts", s.tapTs).commit();
    }

    /** Remove an event the server has dealt with, and keep its answer. */
    private static synchronized void settled(Context c, String type, String uuid, JSONObject answer) {
        JSONArray left = new JSONArray(), queue = load(c).queue;
        for (int i = 0; i < queue.length(); i++) {
            JSONObject ev = queue.optJSONObject(i);
            if (!(type.equals(ev.optString("type")) && uuid.equals(ev.optString("uuid")))) left.put(ev);
        }
        SharedPreferences.Editor e = prefs(c).edit().putString("file", left.toString());
        if (answer != null) e.putString("serveur", answer.toString()).putLong("recu", System.currentTimeMillis());
        e.commit();
    }

    /** Send the waiting taps in order, then read the state. */
    static int sync(Context c) {
        synchronized (NETWORK) {
            String key = prefs(c).getString("cle", "");
            if (key.isEmpty()) return UNLINKED;
            try {
                while (true) {
                    JSONObject ev = load(c).queue.optJSONObject(0);
                    Answer a = call(key, ev);
                    if (a.code == 401) {
                        // Taps stay in the queue: they leave once the widget is linked again
                        prefs(c).edit().remove("cle").commit();
                        return UNLINKED;
                    }
                    if (a.code == 422 && ev != null) {
                        settled(c, ev.optString("type"), ev.optString("uuid"), null);
                        continue;
                    }
                    if (a.state == null) return OFFLINE;
                    settled(c, ev == null ? "" : ev.optString("type"), ev == null ? "" : ev.optString("uuid"), a.state);
                    if (load(c).queue.length() == 0) return OK;
                }
            } catch (IOException e) {
                return OFFLINE;
            }
        }
    }

    /** Try a key and keep it only if the server accepts it: a stray link cannot unlink the widget. */
    static int link(Context c, Uri link) {
        String key = link.getQueryParameter("cle");
        if (key == null || !key.matches("[A-Za-z0-9_-]{43}")) return UNLINKED;
        synchronized (NETWORK) {
            try {
                Answer a = call(key, null);
                if (a.state == null) return a.code == 401 ? UNLINKED : OFFLINE;
                prefs(c).edit().putString("cle", key).commit();
            } catch (IOException e) {
                return OFFLINE;
            }
        }
        return sync(c);
    }

    private static final class Answer {
        int code;
        JSONObject state;
    }

    private static Answer call(String key, JSONObject event) throws IOException {
        HttpURLConnection h = (HttpURLConnection) new URL(Config.URL + "/api/widget").openConnection();
        try {
            // Under the 10 seconds Android gives a receiver
            h.setConnectTimeout(4000);
            h.setReadTimeout(4000);
            h.setInstanceFollowRedirects(false);
            h.setUseCaches(false);
            h.setRequestProperty("Accept", "application/json");
            h.setRequestProperty("User-Agent", "PudPuffWidget/1.0");
            h.setRequestProperty("X-Widget-Cle", key);
            if (event != null) {
                h.setDoOutput(true);
                h.setRequestProperty("Content-Type", "application/json");
                h.getOutputStream().write(event.toString().getBytes(StandardCharsets.UTF_8));
            }
            Answer a = new Answer();
            a.code = h.getResponseCode();
            if (a.code == 200) {
                try (InputStream in = h.getInputStream()) {
                    ByteArrayOutputStream out = new ByteArrayOutputStream();
                    byte[] b = new byte[4096];
                    for (int n; (n = in.read(b)) > 0 && out.size() < 65536; ) out.write(b, 0, n);
                    JSONObject o = new JSONObject(new String(out.toByteArray(), StandardCharsets.UTF_8));
                    if (o.optBoolean("ok")) a.state = o;
                } catch (JSONException e) {
                    a.state = null; // a Wi-Fi sign-in page, for example
                }
            }
            return a;
        } finally {
            h.disconnect();
        }
    }
}
