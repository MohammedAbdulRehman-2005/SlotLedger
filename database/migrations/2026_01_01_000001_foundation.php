<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        foreach ([
            "users(id bigint unsigned auto_increment primary key,name varchar(100),email varchar(255) not null unique,password varchar(255) not null,role enum('attendee','organizer','admin') default 'attendee' not null,suspended boolean default false,remember_token varchar(100),created_at datetime,updated_at datetime)",
            'sessions(id varchar(255) primary key,user_id bigint unsigned,ip_address varchar(45),user_agent text,payload longtext,last_activity int,index(user_id),index(last_activity))',
            'cache(`key` varchar(255) primary key,value mediumtext,expiration int)',
            'cache_locks(`key` varchar(255) primary key,owner varchar(255),expiration int)',
            'jobs(id bigint unsigned auto_increment primary key,queue varchar(255),payload longtext,attempts tinyint unsigned,reserved_at int unsigned,available_at int unsigned,created_at int unsigned,index(queue))',
            'failed_jobs(id bigint unsigned auto_increment primary key,uuid varchar(255) unique,connection text,queue text,payload longtext,exception longtext,failed_at timestamp default current_timestamp)',
            "events(id bigint unsigned auto_increment primary key,user_id bigint unsigned not null,name varchar(150) not null,description text not null,venue varchar(255) not null,timezone varchar(64) not null,starts_at datetime not null,ends_at datetime not null,opens_at datetime not null,closes_at datetime not null,cancel_at datetime not null,price int unsigned not null,currency enum('INR') default 'INR',published boolean default false,created_at datetime,updated_at datetime,foreign key(user_id) references users(id),index(published,starts_at),check(opens_at<closes_at and closes_at<=starts_at and starts_at<ends_at and cancel_at<=starts_at))",
            'inventory(event_id bigint unsigned primary key,capacity int unsigned not null,held int unsigned not null default 0,confirmed int unsigned not null default 0,foreign key(event_id) references events(id),check(held+confirmed<=capacity))',
            'audits(id bigint unsigned auto_increment primary key,user_id bigint unsigned,action varchar(100),subject bigint unsigned,details json,created_at datetime default current_timestamp,index(action,created_at))',
        ] as $sql) {
            DB::statement("create table $sql engine=InnoDB");
        }
    }

    public function down(): void
    {
        foreach (['audits', 'inventory', 'events', 'failed_jobs', 'jobs', 'cache_locks', 'cache', 'sessions', 'users'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
