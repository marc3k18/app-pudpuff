package ca.kaifi.pudpuff.widget;

import android.app.Activity;
import android.appwidget.AppWidgetManager;
import android.content.ComponentName;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.view.View;
import android.widget.Button;
import android.widget.TextView;

/** Links the widget (link from the Security page of the app) and offers to place it. */
public final class MainActivity extends Activity {
    @Override protected void onCreate(Bundle b) {
        super.onCreate(b);
        setContentView(R.layout.main);
        if (b == null) handle(getIntent()); else showState(null);
    }

    @Override protected void onNewIntent(Intent i) {
        super.onNewIntent(i);
        handle(i);
    }

    private void handle(Intent i) {
        final Uri link = i.getData();
        if (link == null || !"pudpuff".equals(link.getScheme())) { showState(null); return; }
        ((TextView) findViewById(R.id.etat)).setText("Je relie le widget...");
        findViewById(R.id.action).setVisibility(View.GONE);
        new Thread(new Runnable() {
            @Override public void run() {
                final int r = Store.link(getApplicationContext(), link);
                WidgetProvider.show(getApplicationContext());
                runOnUiThread(new Runnable() {
                    @Override public void run() {
                        showState(r == Store.OK ? null : r == Store.UNLINKED ? "Ce lien ne marche plus. Dans Pu d'Puff!, touche encore « Relier le widget »."
                            : "Pas de réponse du serveur. Vérifie le réseau, puis touche encore « Relier le widget » dans Pu d'Puff!.");
                    }
                });
            }
        }).start();
    }

    private void showState(String problem) {
        boolean linked = Store.linked(this);
        final AppWidgetManager m = getSystemService(AppWidgetManager.class);
        final ComponentName me = new ComponentName(this, WidgetProvider.class);
        final boolean place = problem == null && linked && m.getAppWidgetIds(me).length == 0 && m.isRequestPinAppWidgetSupported();
        ((TextView) findViewById(R.id.etat)).setText(problem != null ? problem
            : !linked ? "Pour voir ton compte, relie le widget : dans Pu d'Puff!, menu en haut à droite, Sécurité, « Relier le widget »."
            : place ? "C'est relié. Il reste à mettre le widget sur ton écran d'accueil."
            : "C'est relié. Si le widget n'est pas sur ton écran d'accueil, garde le doigt sur un espace vide, puis choisis Widgets et Pu d'Puff!.");
        Button b = findViewById(R.id.action);
        b.setVisibility(View.VISIBLE);
        b.setText(place ? "Ajouter à l'écran d'accueil" : linked && problem == null ? "Ouvrir Pu d'Puff!" : "Ouvrir la page Sécurité");
        final String page = linked && problem == null ? "/" : "/plus/securite";
        b.setOnClickListener(new View.OnClickListener() {
            @Override public void onClick(View v) {
                if (place) m.requestPinAppWidget(me, null, null);
                else startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(Config.URL + page)));
            }
        });
    }
}
