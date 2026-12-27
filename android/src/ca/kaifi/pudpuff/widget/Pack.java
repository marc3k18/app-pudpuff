package ca.kaifi.pudpuff.widget;

import android.content.Context;
import android.graphics.Bitmap;
import android.graphics.Canvas;
import android.graphics.Paint;
import android.graphics.Path;
import android.graphics.RectF;

/** The row of cigarettes of the day, as in the app: butts for the smoked ones, whole for those left, amber butts over the target. */
final class Pack {
    private static final float W = 5.5f, H = 20, STEP = 9, FILTER = 6.5f, BUTT = 9.5f;

    private Pack() {}

    static Bitmap draw(Context c, int smoked, int allowed) {
        float d = c.getResources().getDisplayMetrics().density;
        int n = Math.max(1, Math.min(60, Math.max(smoked, allowed)));
        Bitmap b = Bitmap.createBitmap(Math.round(((n - 1) * STEP + W + 1) * d), Math.round(H * d), Bitmap.Config.ARGB_8888);
        if (Math.max(smoked, allowed) <= 0) return b;
        Canvas k = new Canvas(b);
        k.scale(d, d);
        Paint p = new Paint(Paint.ANTI_ALIAS_FLAG);
        for (int i = 0; i < n; i++) {
            float x = i * STEP + .5f, top = i < smoked ? H - BUTT : .5f;
            Path shape = new Path();
            shape.addRoundRect(new RectF(x, top, x + W, H - .5f), 1.6f, 1.6f, Path.Direction.CW);
            k.save();
            k.clipPath(shape);
            boolean over = i >= allowed;
            p.setStyle(Paint.Style.FILL);
            p.setColor(c.getColor(over ? R.color.depasse : i < smoked ? R.color.megot : R.color.papier));
            k.drawRect(x, top, x + W, H, p);
            if (i >= smoked) {
                p.setColor(c.getColor(R.color.filtre));
                k.drawRect(x, H - FILTER, x + W, H, p);
            }
            k.restore();
            if (i >= smoked) {
                p.setStyle(Paint.Style.STROKE);
                p.setStrokeWidth(.6f);
                p.setColor(c.getColor(R.color.papier_trait));
                k.save();
                k.clipRect(x - 1, 0, x + W + 1, H - FILTER);
                k.drawPath(shape, p);
                k.restore();
            }
        }
        return b;
    }
}
