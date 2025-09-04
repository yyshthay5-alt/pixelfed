<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            // Dimensions and duration for videos
            $table->unsignedInteger('width')->nullable()->after('size');
            $table->unsignedInteger('height')->nullable()->after('width');
            $table->unsignedInteger('duration_seconds')->nullable()->after('height');

            // HLS fields already exist in older migration; ensure they exist
            if (!Schema::hasColumn('media', 'hls_path')) {
                $table->string('hls_path')->nullable()->after('caption');
            }
            if (!Schema::hasColumn('media', 'hls_transcoded_at')) {
                $table->timestamp('hls_transcoded_at')->nullable()->after('processed_at');
            }

            // Processing state and storage info
            $table->string('transcoding_status')->nullable()->after('hls_transcoded_at'); // pending, submitted, processing, completed, failed
            $table->string('storage_disk')->nullable()->after('transcoding_status'); // e.g., s3
            $table->string('s3_key')->nullable()->after('storage_disk'); // original object key
            $table->string('poster_path')->nullable()->after('thumbnail_path'); // local or s3 path to poster image
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn([
                'width','height','duration_seconds','transcoding_status','storage_disk','s3_key','poster_path'
            ]);
            // do not drop hls_* columns; they might be used by other parts of the app
        });
    }
};
