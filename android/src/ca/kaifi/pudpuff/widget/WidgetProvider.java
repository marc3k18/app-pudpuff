package ca.kaifi.pudpuff.widget;

import android.app.AlarmManager;
import android.app.PendingIntent;
import android.appwidget.AppWidgetManager;
import android.appwidget.AppWidgetProvider;
import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;
import android.net.Uri;
import android.os.SystemClock;
import android.text.SpannableString;
import android.text.Spanned;
import android.text.style.ForegroundColorSpan;
import android.text.style.RelativeSizeSpan;
import android.view.View;
import android.widget.RemoteViews;

public final class WidgetProvider extends AppWidgetProvider {
    private static final String SMOKE = "ca.kaifi.pudpuff.widget.NOTER", UNDO = "ca.kaifi.pudpuff.widget.ANNULER", TICK = "ca.kaifi.pudpuff.widget.TICK";
    private static final long TICK_MS = 5 * 60000L, DAY_MS = 86400000L;

    @Override public void onReceive(Context c, Intent i) {
        String a = i.getAction();
        long now = System.currentTimeMillis();
        if (SMOKE.equals(a)) { if (Store.smoke(c, now)) { show(c); refresh(c); } }
        else if (UNDO.equals(a)) { if (Store.undo(c, now)) { show(c); refresh(c); } }
        else if (TICK.equals(a)) { show(c); refresh(c); }
        else super.onReceive(c, i);
    }

    /** Placed, restarted, or every 30 minutes. */
    @Override public void onUpdate(Context c, AppWidgetManager m, int[] ids) {
        // Not a wake-up alarm: while the phone sleeps it waits, and runs as soon as the phone is picked up
        c.getSystemService(AlarmManager.class).setInexactRepeating(AlarmManager.ELAPSED_REALTIME,
            SystemClock.elapsedRealtime() + TICK_MS, TICK_MS, self(c, TICK));
        show(c);
        refresh(c);
    }

    @Override public void onDisabled(Context c) {
        c.getSystemService(AlarmManager.class).cancel(self(c, TICK));
    }

    private void refresh(final Context c) {
        if (!Store.linked(c)) return;
        final PendingResult done = goAsync();
        new Thread(new Runnable() {
            @Override public void run() {
                try {
                    if (Store.sync(c) == Store.OFFLINE && Store.load(c).queue.length() > 0) SyncJob.schedule(c);
                    show(c);
                } finally {
                    if (done != null) done.finish();
                }
            }
        }).start();
    }

    private static PendingIntent self(Context c, String action) {
        return PendingIntent.getBroadcast(c, 0, new Intent(c, WidgetProvider.class).setAction(action), PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
    }

    static PendingIntent open(Context c, String path) {
        return PendingIntent.getActivity(c, path.hashCode(), new Intent(Intent.ACTION_VIEW, Uri.parse(Config.URL + path)).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK),
            PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
    }

    static void show(Context c) {
        AppWidgetManager.getInstance(c).updateAppWidget(new ComponentName(c, WidgetProvider.class), views(c, System.currentTimeMillis()));
    }

    static RemoteViews views(Context c, long now) {
        RemoteViews v = new RemoteViews(c.getPackageName(), R.layout.widget);
        State s = Store.load(c);
        s.compute(now);
        boolean linked = Store.linked(c), over = s.allowed >= 0 && s.smoked > s.allowed;

        SpannableString count = new SpannableString(s.server == null ? "\u2026" : s.smoked + (s.allowed >= 0 ? " / " + s.allowed : ""));
        int slash = count.toString().indexOf(" /");
        if (over) count.setSpan(new ForegroundColorSpan(c.getColor(R.color.depasse)), 0, slash, Spanned.SPAN_EXCLUSIVE_EXCLUSIVE);
        if (slash > 0) count.setSpan(new RelativeSizeSpan(.75f), slash, count.length(), Spanned.SPAN_EXCLUSIVE_EXCLUSIVE);
        v.setTextViewText(R.id.compte, count);
        v.setTextViewText(R.id.compte_nom, over ? (s.smoked - s.allowed) + " de plus" : c.getString(R.string.aujourdhui));

        long since = Math.max(0, now - s.last);
        boolean clock = s.last > 0 && since < DAY_MS;
        v.setViewVisibility(R.id.temps, clock ? View.VISIBLE : View.GONE);
        v.setViewVisibility(R.id.temps_texte, clock ? View.GONE : View.VISIBLE);
        v.setChronometer(R.id.temps, SystemClock.elapsedRealtime() - since, null, clock);
        if (!clock) v.setTextViewText(R.id.temps_texte, s.last > 0 ? State.longDuration(since) : "\u2026");
        v.setTextViewText(R.id.temps_nom, s.last > 0 || s.server == null ? c.getString(R.string.depuis) : "aucune notée");

        String notice = !linked ? (s.queue.length() > 0 ? "Accès coupé : relie pour envoyer" : "Pas encore relié")
            : s.queue.length() > 0 && now - s.queue.optJSONObject(0).optLong("ts") > 15000 ? "En attente du réseau"
            : s.allowed < 0 && s.server != null ? "Nouvelle journée, sans réseau" : null;
        v.setViewVisibility(R.id.avis, notice == null ? View.GONE : View.VISIBLE);
        if (notice != null) v.setTextViewText(R.id.avis, notice);
        // The notice takes the place of the labels: a 2-cell widget has no room for both
        v.setViewVisibility(R.id.compte_nom, notice == null ? View.VISIBLE : View.GONE);
        v.setViewVisibility(R.id.temps_nom, notice == null ? View.VISIBLE : View.GONE);

        boolean undo = linked && s.canUndo(now);
        v.setTextViewText(R.id.noter, linked ? (undo ? "Encore une" : c.getString(R.string.noter)) : "Relier le widget");
        v.setViewVisibility(R.id.annuler, undo ? View.VISIBLE : View.GONE);
        v.setOnClickPendingIntent(R.id.noter, linked ? self(c, SMOKE) : open(c, "/plus/securite"));
        v.setOnClickPendingIntent(R.id.annuler, self(c, UNDO));
        v.setOnClickPendingIntent(R.id.valeurs, open(c, "/"));
        return v;
    }
}
