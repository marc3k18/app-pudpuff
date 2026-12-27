package ca.kaifi.pudpuff.widget;

import android.app.AlarmManager;
import android.app.PendingIntent;
import android.appwidget.AppWidgetManager;
import android.appwidget.AppWidgetProvider;
import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;
import android.content.res.Configuration;
import android.graphics.drawable.Icon;
import android.net.Uri;
import android.os.Build;
import android.os.SystemClock;
import android.text.SpannableString;
import android.text.Spanned;
import android.text.style.ForegroundColorSpan;
import android.text.style.RelativeSizeSpan;
import android.util.SizeF;
import android.view.View;
import android.widget.RemoteViews;
import java.util.HashMap;
import java.util.Map;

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
        if (Build.VERSION.SDK_INT < 31) return views(c, now, false);
        // The launcher picks the one that fits, also while the widget is resized
        Map<SizeF, RemoteViews> sizes = new HashMap<>();
        sizes.put(new SizeF(100, 40), views(c, now, false));
        sizes.put(new SizeF(290, 40), views(c, now, true));
        return new RemoteViews(sizes);
    }

    static RemoteViews views(Context c, long now, boolean wide) {
        RemoteViews v = new RemoteViews(c.getPackageName(), R.layout.widget);
        State s = Store.load(c);
        s.compute(now);
        boolean linked = Store.linked(c), known = s.server != null, over = s.allowed >= 0 && s.smoked > s.allowed, undo = linked && s.canUndo(now);

        SpannableString count = new SpannableString(!known ? (linked ? "\u2026" : "Pu d'Puff!") : s.smoked + (s.allowed >= 0 ? " / " + s.allowed : ""));
        int slash = known ? count.toString().indexOf(" /") : -1;
        if (over) count.setSpan(new ForegroundColorSpan(c.getColor(R.color.depasse)), 0, slash, Spanned.SPAN_EXCLUSIVE_EXCLUSIVE);
        if (slash > 0) count.setSpan(new RelativeSizeSpan(.7f), slash, count.length(), Spanned.SPAN_EXCLUSIVE_EXCLUSIVE);
        v.setTextViewText(R.id.compte, count);
        if (known) v.setContentDescription(R.id.compte, s.smoked + (s.allowed >= 0 ? " sur " + s.allowed : "") + " aujourd'hui");

        long since = Math.max(0, now - s.last);
        // Right after a tap, a narrow widget gives the room of the time (a few minutes) to the undo button
        boolean time = s.last > 0 && (wide || !undo), clock = time && since < DAY_MS;
        v.setViewVisibility(R.id.temps, clock ? View.VISIBLE : View.GONE);
        v.setViewVisibility(R.id.temps_texte, time && !clock ? View.VISIBLE : View.GONE);
        v.setViewVisibility(R.id.temps_nom, time && wide && !undo ? View.VISIBLE : View.GONE);
        v.setChronometer(R.id.temps, SystemClock.elapsedRealtime() - since, null, clock);
        if (time && !clock) v.setTextViewText(R.id.temps_texte, State.longDuration(since));

        String notice = !linked ? (s.queue.length() > 0 ? "Accès coupé, à relier" : "Touche + pour relier")
            : s.queue.length() > 0 && now - s.queue.optJSONObject(0).optLong("ts") > 15000 ? "En attente du réseau"
            : s.allowed < 0 && known ? "Nouvelle journée, sans réseau" : null;
        v.setViewVisibility(R.id.avis, notice == null ? View.GONE : View.VISIBLE);
        v.setViewVisibility(R.id.rangee, notice == null ? View.VISIBLE : View.GONE);
        if (notice != null) v.setTextViewText(R.id.avis, notice);
        else if (Build.VERSION.SDK_INT < 31) v.setImageViewBitmap(R.id.rangee, Pack.draw(c, s.smoked, s.allowed));
        else v.setIcon(R.id.rangee, "setImageIcon", Icon.createWithBitmap(Pack.draw(theme(c, Configuration.UI_MODE_NIGHT_NO), s.smoked, s.allowed)),
                Icon.createWithBitmap(Pack.draw(theme(c, Configuration.UI_MODE_NIGHT_YES), s.smoked, s.allowed)));

        v.setViewVisibility(R.id.annuler, undo ? View.VISIBLE : View.GONE);
        v.setContentDescription(R.id.noter, linked ? c.getString(R.string.noter) : "Relier le widget");
        v.setOnClickPendingIntent(R.id.noter, linked ? self(c, SMOKE) : open(c, "/plus/securite"));
        v.setOnClickPendingIntent(R.id.annuler, self(c, UNDO));
        v.setOnClickPendingIntent(R.id.valeurs, open(c, linked ? "/" : "/plus/securite"));
        return v;
    }

    private static Context theme(Context c, int night) {
        Configuration k = new Configuration(c.getResources().getConfiguration());
        k.uiMode = k.uiMode & ~Configuration.UI_MODE_NIGHT_MASK | night;
        return c.createConfigurationContext(k);
    }
}
