<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Migration de référence : le schéma Laravel (branche upgrade13) des tables reprises par Symfony.
 *
 * Généré avec pg_dump --schema-only depuis une base Laravel à jour. Sur une copie de la base
 * Laravel (et en production), les tables existent déjà : cette migration y est marquée comme
 * jouée sans être exécutée (bin/refresh-local-db). Elle ne s'exécute que sur une base vide
 * (tests, CI). Les tables propres à Laravel (jobs, cache, sessions, pulse_*…) n'y figurent pas.
 */
final class Version20261216000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma Laravel de référence (19 tables)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE api_usages ( id bigint NOT NULL, user_id bigint NOT NULL, endpoint character varying(255) NOT NULL, method character varying(10) NOT NULL, response_status smallint, response_time_ms integer, created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone )');
        $this->addSql('CREATE SEQUENCE api_usages_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE api_usages_id_seq OWNED BY api_usages.id');
        $this->addSql('CREATE TABLE audit_logs ( id bigint NOT NULL, message character varying(255) NOT NULL, context text NOT NULL, user_id bigint, ip_address character varying(45), created_at timestamp(0) without time zone NOT NULL, guard character varying(255) )');
        $this->addSql('CREATE SEQUENCE audit_logs_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE audit_logs_id_seq OWNED BY audit_logs.id');
        $this->addSql('CREATE TABLE backup_destinations ( id bigint NOT NULL, user_id bigint NOT NULL, label character varying(255) NOT NULL, type character varying(255) NOT NULL, s3_access_key text, s3_secret_key text, s3_bucket_name text, custom_s3_region character varying(255), custom_s3_endpoint text, created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone, path_style_endpoint boolean DEFAULT false NOT NULL, status character varying(255) DEFAULT \'unknown\'::character varying NOT NULL, sftp_host character varying(255), sftp_port integer, sftp_username character varying(255), sftp_path character varying(255) )');
        $this->addSql('CREATE SEQUENCE backup_destinations_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE backup_destinations_id_seq OWNED BY backup_destinations.id');
        $this->addSql('CREATE TABLE backup_task_data ( id bigint NOT NULL, backup_task_id bigint NOT NULL, size bigint, duration character varying(255) NOT NULL, created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone )');
        $this->addSql('COMMENT ON COLUMN backup_task_data.size IS \'The size of the backup data in bytes, whether it is DB or files etc.\'');
        $this->addSql('CREATE SEQUENCE backup_task_data_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE backup_task_data_id_seq OWNED BY backup_task_data.id');
        $this->addSql('CREATE TABLE backup_task_logs ( id bigint NOT NULL, backup_task_id bigint NOT NULL, output text NOT NULL, created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone, finished_at timestamp(0) without time zone, successful_at timestamp(0) without time zone )');
        $this->addSql('CREATE SEQUENCE backup_task_logs_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE backup_task_logs_id_seq OWNED BY backup_task_logs.id');
        $this->addSql('CREATE TABLE backup_task_notification_streams ( id bigint NOT NULL, backup_task_id bigint NOT NULL, notification_stream_id bigint NOT NULL, created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone )');
        $this->addSql('CREATE SEQUENCE backup_task_notification_streams_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE backup_task_notification_streams_id_seq OWNED BY backup_task_notification_streams.id');
        $this->addSql('CREATE TABLE backup_task_script ( backup_task_id bigint NOT NULL, script_id uuid NOT NULL, created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone )');
        $this->addSql('CREATE TABLE backup_tasks ( id bigint NOT NULL, label character varying(255) NOT NULL, description text, source_path character varying(255), user_id bigint NOT NULL, backup_destination_id bigint NOT NULL, remote_server_id bigint, status character varying(255) DEFAULT \'ready\'::character varying NOT NULL, frequency character varying(255), custom_cron_expression character varying(255), last_run_at timestamp(0) without time zone, created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone, time_to_run_at character varying(255), last_scheduled_weekly_run_at timestamp(0) without time zone, maximum_backups_to_keep integer DEFAULT 5 NOT NULL, type character varying(255) DEFAULT \'files\'::character varying NOT NULL, database_name character varying(255), paused_at timestamp(0) without time zone, appended_file_name character varying(255), last_script_update_at timestamp(0) without time zone, store_path character varying(255), excluded_database_tables character varying(255), encryption_password character varying(255), favourited_at timestamp(0) without time zone, webhook_token character varying(64), run_webhook_last_used_at timestamp(0) without time zone, database_type character varying(255), database_host character varying(255), database_port integer, CONSTRAINT backup_tasks_frequency_check CHECK (((frequency)::text = ANY (ARRAY[(\'daily\'::character varying)::text, (\'weekly\'::character varying)::text]))) )');
        $this->addSql('COMMENT ON COLUMN backup_tasks.custom_cron_expression IS \'Cron expression for scheduling the backup task\'');
        $this->addSql('CREATE SEQUENCE backup_tasks_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE backup_tasks_id_seq OWNED BY backup_tasks.id');
        $this->addSql('CREATE TABLE notification_streams ( id bigint NOT NULL, label character varying(255) NOT NULL, type character varying(255) NOT NULL, value character varying(255), user_id bigint NOT NULL, created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone, receive_successful_backup_notifications timestamp(0) without time zone DEFAULT \'2025-10-31 14:06:11\'::timestamp without time zone, receive_failed_backup_notifications timestamp(0) without time zone DEFAULT \'2025-10-31 14:06:11\'::timestamp without time zone, additional_field_one text, additional_field_two text )');
        $this->addSql('COMMENT ON COLUMN notification_streams.value IS \'The type of notification stream, if its email it will be the email address etc.\'');
        $this->addSql('CREATE SEQUENCE notification_streams_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE notification_streams_id_seq OWNED BY notification_streams.id');
        $this->addSql('CREATE TABLE personal_access_tokens ( id bigint NOT NULL, tokenable_type character varying(255) NOT NULL, tokenable_id bigint NOT NULL, name character varying(255) NOT NULL, token character varying(64) NOT NULL, abilities text, last_used_at timestamp(0) without time zone, expires_at timestamp(0) without time zone, created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone, mobile_at timestamp(0) without time zone, last_notification_sent_at timestamp(0) without time zone )');
        $this->addSql('CREATE SEQUENCE personal_access_tokens_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE personal_access_tokens_id_seq OWNED BY personal_access_tokens.id');
        $this->addSql('CREATE TABLE remote_servers ( id bigint NOT NULL, user_id bigint NOT NULL, label character varying(255) NOT NULL, ip_address character varying(255) NOT NULL, username character varying(255) NOT NULL, port character varying(255) DEFAULT \'22\'::character varying NOT NULL, last_connected_at timestamp(0) without time zone, created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone, connectivity_status character varying(255), database_password character varying(255), marked_for_deletion_at timestamp(0) without time zone, database_username character varying(255) )');
        $this->addSql('CREATE SEQUENCE remote_servers_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE remote_servers_id_seq OWNED BY remote_servers.id');
        $this->addSql('CREATE TABLE scripts ( id uuid NOT NULL, user_id bigint NOT NULL, label character varying(255) NOT NULL, type character varying(255) NOT NULL, script text NOT NULL, created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone, successful_at timestamp(0) without time zone, output text )');
        $this->addSql('COMMENT ON COLUMN scripts.type IS \'prescript or postscript\'');
        $this->addSql('CREATE TABLE taggables ( tag_id bigint NOT NULL, taggable_type character varying(255) NOT NULL, taggable_id bigint NOT NULL )');
        $this->addSql('CREATE TABLE tags ( id bigint NOT NULL, label character varying(255) NOT NULL, description text, user_id bigint NOT NULL, created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone, colour character varying(255) )');
        $this->addSql('CREATE SEQUENCE tags_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE tags_id_seq OWNED BY tags.id');
        $this->addSql('CREATE TABLE two_factor_authentications ( id bigint NOT NULL, authenticatable_type character varying(255) NOT NULL, authenticatable_id bigint NOT NULL, shared_secret text NOT NULL, enabled_at timestamp(0) with time zone, label character varying(255) NOT NULL, digits smallint DEFAULT \'6\'::smallint NOT NULL, seconds smallint DEFAULT \'30\'::smallint NOT NULL, "window" smallint DEFAULT \'0\'::smallint NOT NULL, algorithm character varying(16) DEFAULT \'sha1\'::character varying NOT NULL, recovery_codes text, recovery_codes_generated_at timestamp(0) with time zone, safe_devices json, created_at timestamp(0) with time zone, updated_at timestamp(0) with time zone )');
        $this->addSql('CREATE SEQUENCE two_factor_authentications_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE two_factor_authentications_id_seq OWNED BY two_factor_authentications.id');
        $this->addSql('CREATE TABLE user_connections ( id bigint NOT NULL, user_id bigint NOT NULL, provider_name character varying(255) NOT NULL, provider_user_id character varying(255) NOT NULL, provider_email character varying(255), access_token text, refresh_token text, token_expires_at timestamp(0) without time zone, scopes json, created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone )');
        $this->addSql('CREATE SEQUENCE user_connections_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE user_connections_id_seq OWNED BY user_connections.id');
        $this->addSql('CREATE TABLE user_dismissals ( id bigint NOT NULL, user_id bigint NOT NULL, dismissable_type character varying(255) NOT NULL, dismissable_id character varying(255) NOT NULL, dismissed_at timestamp(0) without time zone NOT NULL, created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone )');
        $this->addSql('CREATE SEQUENCE user_dismissals_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE user_dismissals_id_seq OWNED BY user_dismissals.id');
        $this->addSql('CREATE TABLE user_suspensions ( id bigint NOT NULL, user_id bigint NOT NULL, admin_user_id bigint, suspended_at timestamp(0) without time zone, suspended_until timestamp(0) without time zone, lifted_at timestamp(0) without time zone, lifted_by_admin_user_id bigint, suspended_reason character varying(255), private_note text, unsuspension_note text, notify_user_upon_suspension_being_lifted_at timestamp(0) without time zone, created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone )');
        $this->addSql('CREATE SEQUENCE user_suspensions_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE user_suspensions_id_seq OWNED BY user_suspensions.id');
        $this->addSql('CREATE TABLE users ( id bigint NOT NULL, name character varying(255) NOT NULL, email character varying(255) NOT NULL, email_verified_at timestamp(0) without time zone, password character varying(255), remember_token character varying(100), created_at timestamp(0) without time zone, updated_at timestamp(0) without time zone, timezone character varying(255) DEFAULT \'UTC\'::character varying NOT NULL, preferred_backup_destination_id bigint, language character varying(255) DEFAULT \'en\'::character varying NOT NULL, gravatar_email character varying(255), weekly_summary_opt_in_at timestamp(0) without time zone, pagination_count integer DEFAULT 15 NOT NULL, last_two_factor_at timestamp(0) without time zone, last_two_factor_ip character varying(45), two_factor_verified_token character varying(100), quiet_until timestamp(0) without time zone, registration_ip inet, most_recent_login_ip inet, last_login_at timestamp(0) without time zone )');
        $this->addSql('CREATE SEQUENCE users_id_seq START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1');
        $this->addSql('ALTER SEQUENCE users_id_seq OWNED BY users.id');
        $this->addSql('ALTER TABLE ONLY api_usages ALTER COLUMN id SET DEFAULT nextval(\'api_usages_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY audit_logs ALTER COLUMN id SET DEFAULT nextval(\'audit_logs_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY backup_destinations ALTER COLUMN id SET DEFAULT nextval(\'backup_destinations_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY backup_task_data ALTER COLUMN id SET DEFAULT nextval(\'backup_task_data_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY backup_task_logs ALTER COLUMN id SET DEFAULT nextval(\'backup_task_logs_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY backup_task_notification_streams ALTER COLUMN id SET DEFAULT nextval(\'backup_task_notification_streams_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY backup_tasks ALTER COLUMN id SET DEFAULT nextval(\'backup_tasks_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY notification_streams ALTER COLUMN id SET DEFAULT nextval(\'notification_streams_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY personal_access_tokens ALTER COLUMN id SET DEFAULT nextval(\'personal_access_tokens_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY remote_servers ALTER COLUMN id SET DEFAULT nextval(\'remote_servers_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY tags ALTER COLUMN id SET DEFAULT nextval(\'tags_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY two_factor_authentications ALTER COLUMN id SET DEFAULT nextval(\'two_factor_authentications_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY user_connections ALTER COLUMN id SET DEFAULT nextval(\'user_connections_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY user_dismissals ALTER COLUMN id SET DEFAULT nextval(\'user_dismissals_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY user_suspensions ALTER COLUMN id SET DEFAULT nextval(\'user_suspensions_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY users ALTER COLUMN id SET DEFAULT nextval(\'users_id_seq\'::regclass)');
        $this->addSql('ALTER TABLE ONLY api_usages ADD CONSTRAINT api_usages_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY audit_logs ADD CONSTRAINT audit_logs_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY backup_destinations ADD CONSTRAINT backup_destinations_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY backup_task_data ADD CONSTRAINT backup_task_data_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY backup_task_logs ADD CONSTRAINT backup_task_logs_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY backup_task_notification_streams ADD CONSTRAINT backup_task_notification_streams_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY backup_task_script ADD CONSTRAINT backup_task_script_pkey PRIMARY KEY (backup_task_id, script_id)');
        $this->addSql('ALTER TABLE ONLY backup_tasks ADD CONSTRAINT backup_tasks_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY notification_streams ADD CONSTRAINT notification_streams_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY personal_access_tokens ADD CONSTRAINT personal_access_tokens_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY personal_access_tokens ADD CONSTRAINT personal_access_tokens_token_unique UNIQUE (token)');
        $this->addSql('ALTER TABLE ONLY remote_servers ADD CONSTRAINT remote_servers_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY scripts ADD CONSTRAINT scripts_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY taggables ADD CONSTRAINT taggables_tag_id_taggable_id_taggable_type_unique UNIQUE (tag_id, taggable_id, taggable_type)');
        $this->addSql('ALTER TABLE ONLY tags ADD CONSTRAINT tags_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY two_factor_authentications ADD CONSTRAINT two_factor_authenticatable_unique UNIQUE (authenticatable_type, authenticatable_id)');
        $this->addSql('ALTER TABLE ONLY two_factor_authentications ADD CONSTRAINT two_factor_authentications_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY user_connections ADD CONSTRAINT user_connections_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY user_dismissals ADD CONSTRAINT user_dismissals_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY user_dismissals ADD CONSTRAINT user_dismissals_user_id_dismissable_type_dismissable_id_unique UNIQUE (user_id, dismissable_type, dismissable_id)');
        $this->addSql('ALTER TABLE ONLY user_suspensions ADD CONSTRAINT user_suspensions_pkey PRIMARY KEY (id)');
        $this->addSql('ALTER TABLE ONLY users ADD CONSTRAINT users_email_unique UNIQUE (email)');
        $this->addSql('ALTER TABLE ONLY users ADD CONSTRAINT users_pkey PRIMARY KEY (id)');
        $this->addSql('CREATE INDEX api_usages_user_id_created_at_index ON api_usages USING btree (user_id, created_at)');
        $this->addSql('CREATE INDEX backup_tasks_label_index ON backup_tasks USING btree (label)');
        $this->addSql('CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_index ON personal_access_tokens USING btree (tokenable_type, tokenable_id)');
        $this->addSql('CREATE INDEX taggables_taggable_type_taggable_id_index ON taggables USING btree (taggable_type, taggable_id)');
        $this->addSql('CREATE INDEX two_factor_authenticatable_index ON two_factor_authentications USING btree (authenticatable_type, authenticatable_id)');
        $this->addSql('CREATE INDEX user_dismissals_dismissable_type_dismissable_id_index ON user_dismissals USING btree (dismissable_type, dismissable_id)');
        $this->addSql('ALTER TABLE ONLY api_usages ADD CONSTRAINT api_usages_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY backup_destinations ADD CONSTRAINT backup_destinations_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY backup_task_data ADD CONSTRAINT backup_task_data_backup_task_id_foreign FOREIGN KEY (backup_task_id) REFERENCES backup_tasks(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY backup_task_logs ADD CONSTRAINT backup_task_logs_backup_task_id_foreign FOREIGN KEY (backup_task_id) REFERENCES backup_tasks(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY backup_task_notification_streams ADD CONSTRAINT backup_task_notification_streams_backup_task_id_foreign FOREIGN KEY (backup_task_id) REFERENCES backup_tasks(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY backup_task_notification_streams ADD CONSTRAINT backup_task_notification_streams_notification_stream_id_foreign FOREIGN KEY (notification_stream_id) REFERENCES notification_streams(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY backup_task_script ADD CONSTRAINT backup_task_script_backup_task_id_foreign FOREIGN KEY (backup_task_id) REFERENCES backup_tasks(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY backup_task_script ADD CONSTRAINT backup_task_script_script_id_foreign FOREIGN KEY (script_id) REFERENCES scripts(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY backup_tasks ADD CONSTRAINT backup_tasks_backup_destination_id_foreign FOREIGN KEY (backup_destination_id) REFERENCES backup_destinations(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY backup_tasks ADD CONSTRAINT backup_tasks_remote_server_id_foreign FOREIGN KEY (remote_server_id) REFERENCES remote_servers(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY backup_tasks ADD CONSTRAINT backup_tasks_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY notification_streams ADD CONSTRAINT notification_streams_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY remote_servers ADD CONSTRAINT remote_servers_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY scripts ADD CONSTRAINT scripts_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id)');
        $this->addSql('ALTER TABLE ONLY taggables ADD CONSTRAINT taggables_tag_id_foreign FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY tags ADD CONSTRAINT tags_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY user_connections ADD CONSTRAINT user_connections_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY user_dismissals ADD CONSTRAINT user_dismissals_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY user_suspensions ADD CONSTRAINT user_suspensions_admin_user_id_foreign FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY user_suspensions ADD CONSTRAINT user_suspensions_lifted_by_admin_user_id_foreign FOREIGN KEY (lifted_by_admin_user_id) REFERENCES users(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY user_suspensions ADD CONSTRAINT user_suspensions_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ONLY users ADD CONSTRAINT users_preferred_backup_destination_id_foreign FOREIGN KEY (preferred_backup_destination_id) REFERENCES backup_destinations(id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS users CASCADE');
        $this->addSql('DROP TABLE IF EXISTS user_suspensions CASCADE');
        $this->addSql('DROP TABLE IF EXISTS user_dismissals CASCADE');
        $this->addSql('DROP TABLE IF EXISTS user_connections CASCADE');
        $this->addSql('DROP TABLE IF EXISTS two_factor_authentications CASCADE');
        $this->addSql('DROP TABLE IF EXISTS tags CASCADE');
        $this->addSql('DROP TABLE IF EXISTS taggables CASCADE');
        $this->addSql('DROP TABLE IF EXISTS scripts CASCADE');
        $this->addSql('DROP TABLE IF EXISTS remote_servers CASCADE');
        $this->addSql('DROP TABLE IF EXISTS personal_access_tokens CASCADE');
        $this->addSql('DROP TABLE IF EXISTS notification_streams CASCADE');
        $this->addSql('DROP TABLE IF EXISTS backup_tasks CASCADE');
        $this->addSql('DROP TABLE IF EXISTS backup_task_script CASCADE');
        $this->addSql('DROP TABLE IF EXISTS backup_task_notification_streams CASCADE');
        $this->addSql('DROP TABLE IF EXISTS backup_task_logs CASCADE');
        $this->addSql('DROP TABLE IF EXISTS backup_task_data CASCADE');
        $this->addSql('DROP TABLE IF EXISTS backup_destinations CASCADE');
        $this->addSql('DROP TABLE IF EXISTS audit_logs CASCADE');
        $this->addSql('DROP TABLE IF EXISTS api_usages CASCADE');
    }
}
