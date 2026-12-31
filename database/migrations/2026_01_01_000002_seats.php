<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        foreach ([
            "bookings(id bigint unsigned auto_increment primary key,event_id bigint unsigned not null,user_id bigint unsigned not null,state enum('held','confirmed','waiting','expired','cancelled') not null,active tinyint generated always as(if(state in ('waiting','held','confirmed'),1,null)) stored,expires_at datetime,confirmed_at datetime,cancelled_at datetime,created_at datetime default current_timestamp,unique(event_id,user_id,active),index(state,expires_at),index(event_id,state,id),index(user_id,event_id),foreign key(user_id) references users(id),foreign key(event_id) references events(id),check((state='held')=(expires_at is not null)))",
            'requests(user_id bigint unsigned not null,nonce char(36) not null,booking_id bigint unsigned not null,primary key(user_id,nonce),foreign key(booking_id) references bookings(id),foreign key(user_id) references users(id))',
            'notifications(id bigint unsigned auto_increment primary key,booking_id bigint unsigned not null unique,created_at datetime default current_timestamp,foreign key(booking_id) references bookings(id))',
            'tickets(booking_id bigint unsigned primary key,token char(64) character set ascii collate ascii_bin not null unique,revoked_at datetime,checked_at datetime,checked_by bigint unsigned,foreign key(booking_id) references bookings(id),foreign key(checked_by) references users(id))',
        ] as $sql) {
            DB::statement("create table $sql engine=InnoDB");
        }
    }

    public function down(): void
    {
        foreach (['tickets', 'notifications', 'requests', 'bookings'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
