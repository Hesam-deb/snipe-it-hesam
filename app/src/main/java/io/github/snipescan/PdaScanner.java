package io.github.snipescan;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.IntentFilter;
import android.content.SharedPreferences;
import android.os.Build;
import android.util.Log;

import java.nio.charset.StandardCharsets;
import java.util.function.Consumer;

/**
 * The built-in scanner of Point Mobile PDAs (tested on the PM84).
 *
 * While the app is open it asks the scanner to send each code as a broadcast, and puts the person's
 * own setting back afterwards. The vendor classes live on the device, so they are reached by name;
 * on any other phone nothing happens.
 */
public class PdaScanner extends BroadcastReceiver {
    private static final String EVENT = "device.scanner.EVENT";
    private static final String VALUE = "EXTRA_EVENT_DECODE_VALUE";
    private static final int TYPE_EVENT = 3;

    private final Consumer<String> onScan;
    private final Object manager;
    private int previousType;
    private boolean running;

    public PdaScanner(Consumer<String> onScan) {
        this.onScan = onScan;
        Object found = null;
        try {
            found = Class.forName("device.sdk.ScanManager").getConstructor().newInstance();
        } catch (ReflectiveOperationException | LinkageError e) {
            Log.i("SnipeScan", "No built-in scanner: " + e);
        }
        manager = found;
    }

    public boolean isPresent() {
        return manager != null;
    }

    public void start(Context context) {
        if (manager == null || running) return;
        try {
            // Kept on disk: if the app is killed while open, the next start still knows the person's own setting.
            SharedPreferences saved = context.getSharedPreferences("scanner", Context.MODE_PRIVATE);
            previousType = saved.getInt("before", (int) manager.getClass().getMethod("aDecodeGetResultType").invoke(manager));
            saved.edit().putInt("before", previousType).apply();
            setType(TYPE_EVENT);
        } catch (ReflectiveOperationException e) {
            Log.w("SnipeScan", "The scanner did not accept the setting", e);
            return;
        }
        // The scanner service is another app, so the receiver has to be open to other apps.
        if (Build.VERSION.SDK_INT >= 33) context.registerReceiver(this, new IntentFilter(EVENT), Context.RECEIVER_EXPORTED);
        else context.registerReceiver(this, new IntentFilter(EVENT));
        running = true;
    }

    public void stop(Context context) {
        if (!running) return;
        running = false;
        context.unregisterReceiver(this);
        try {
            setType(previousType);
            context.getSharedPreferences("scanner", Context.MODE_PRIVATE).edit().clear().apply();
        } catch (ReflectiveOperationException e) {
            Log.w("SnipeScan", "Could not restore the scanner setting", e);
        }
    }

    private void setType(int type) throws ReflectiveOperationException {
        manager.getClass().getMethod("aDecodeSetResultType", int.class).invoke(manager, type);
    }

    @Override
    public void onReceive(Context context, Intent intent) {
        Object value = intent.getExtras() == null ? null : intent.getExtras().get(VALUE);
        String code = value instanceof byte[] ? new String((byte[]) value, StandardCharsets.UTF_8) : value == null ? "" : value.toString();
        code = code.trim();
        // A press that read nothing comes with the text READ_FAIL.
        if (!code.isEmpty() && !code.equals("READ_FAIL")) onScan.accept(code);
    }
}
