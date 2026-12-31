<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        foreach ([
            "payments(booking_id bigint unsigned primary key,amount int unsigned not null,currency enum('INR') default 'INR',receipt char(36) not null unique,order_ref varchar(80) unique,payment_ref varchar(80) unique,status enum('creating','ordered','review','captured','late') not null,created_at datetime default current_timestamp,updated_at datetime default current_timestamp on update current_timestamp,captured_at datetime,index(status,updated_at),foreign key(booking_id) references bookings(id),check(amount>=100))",
            "refunds(booking_id bigint unsigned primary key,receipt char(36) not null unique,refund_ref varchar(80) unique,status enum('requested','submitted','pending','processed','failed','review') not null,created_at datetime default current_timestamp,updated_at datetime default current_timestamp on update current_timestamp,index(status,updated_at),foreign key(booking_id) references payments(booking_id))",
            "inbox(id bigint unsigned auto_increment primary key,event_ref varchar(128) not null unique,kind varchar(50),payment_ref varchar(80),order_ref varchar(80),refund_ref varchar(80),status enum('received','processed','review') default 'received',reason varchar(100),created_at datetime default current_timestamp,updated_at datetime default current_timestamp on update current_timestamp,index(status,updated_at))",
        ] as $sql) {
            DB::statement("create table $sql engine=InnoDB collate=utf8mb4_bin");
        }
    }

    public function down(): void
    {
        foreach (['inbox', 'refunds', 'payments'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
