package ca.kaifi.pudpuff.widget;

import android.app.job.JobInfo;
import android.app.job.JobParameters;
import android.app.job.JobScheduler;
import android.app.job.JobService;
import android.content.ComponentName;
import android.content.Context;

/** Sends the taps made offline as soon as the network is back. */
public final class SyncJob extends JobService {
    static void schedule(Context c) {
        c.getSystemService(JobScheduler.class).schedule(new JobInfo.Builder(1, new ComponentName(c, SyncJob.class))
            .setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY).build());
    }

    @Override public boolean onStartJob(final JobParameters p) {
        new Thread(new Runnable() {
            @Override public void run() {
                boolean again = Store.sync(SyncJob.this) == Store.OFFLINE;
                WidgetProvider.show(SyncJob.this);
                jobFinished(p, again);
            }
        }).start();
        return true;
    }

    @Override public boolean onStopJob(JobParameters p) { return true; }
}
