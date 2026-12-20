/* Swiss Ephemeris declarations for PHP FFI (generated from swephexp.h v2.10.04).
 * PHP FFI does not support #include or macros: plain declarations only.
 * FFI_SCOPE / FFI_LIB are read by FFI::load() (opcache.preload); Loader strips them for FFI::cdef(). */
#define FFI_SCOPE "SWEPH"
#define FFI_LIB "libswe.so"

int32_t swe_heliacal_ut(double tjdstart_ut, double *geopos, double *datm, double *dobs, char *ObjectName, int32_t TypeEvent, int32_t iflag, double *dret, char *serr);
int32_t swe_heliacal_pheno_ut(double tjd_ut, double *geopos, double *datm, double *dobs, char *ObjectName, int32_t TypeEvent, int32_t helflag, double *darr, char *serr);
char * swe_version(char *);
int32_t swe_calc_ut(double tjd_ut, int32_t ipl, int32_t iflag, double *xx, char *serr);
int32_t swe_fixstar2_ut(char *star, double tjd_ut, int32_t iflag, double *xx, char *serr);
int32_t swe_fixstar2_mag(char *star, double *mag, char *serr);
void swe_close(void);
void swe_set_ephe_path(const char *path);
char * swe_get_planet_name(int ipl, char *spname);
void swe_set_topo(double geolon, double geolat, double geoalt);
void swe_set_sid_mode(int32_t sid_mode, double t0, double ayan_t0);
int32_t swe_get_ayanamsa_ex_ut(double tjd_ut, int32_t iflag, double *daya, char *serr);
const char * swe_get_ayanamsa_name(int32_t isidmode);
double swe_julday(int year, int month, int day, double hour, int gregflag);
void swe_revjul(double jd, int gregflag, int *jyear, int *jmon, int *jday, double *jut);
int swe_houses_ex2(double tjd_ut, int32_t iflag, double geolat, double geolon, int hsys, double *cusps, double *ascmc, double *cusp_speed, double *ascmc_speed, char *serr);
double swe_house_pos(double armc, double geolat, double eps, int hsys, double *xpin, char *serr);
const char * swe_house_name(int hsys);
int32_t swe_sol_eclipse_where(double tjd, int32_t ifl, double *geopos, double *attr, char *serr);
int32_t swe_lun_occult_where(double tjd, int32_t ipl, char *starname, int32_t ifl, double *geopos, double *attr, char *serr);
int32_t swe_sol_eclipse_how(double tjd, int32_t ifl, double *geopos, double *attr, char *serr);
int32_t swe_sol_eclipse_when_loc(double tjd_start, int32_t ifl, double *geopos, double *tret, double *attr, int32_t backward, char *serr);
int32_t swe_lun_occult_when_loc(double tjd_start, int32_t ipl, char *starname, int32_t ifl, double *geopos, double *tret, double *attr, int32_t backward, char *serr);
int32_t swe_sol_eclipse_when_glob(double tjd_start, int32_t ifl, int32_t ifltype, double *tret, int32_t backward, char *serr);
int32_t swe_lun_occult_when_glob(double tjd_start, int32_t ipl, char *starname, int32_t ifl, int32_t ifltype, double *tret, int32_t backward, char *serr);
int32_t swe_lun_eclipse_how(double tjd_ut, int32_t ifl, double *geopos, double *attr, char *serr);
int32_t swe_lun_eclipse_when(double tjd_start, int32_t ifl, int32_t ifltype, double *tret, int32_t backward, char *serr);
int32_t swe_lun_eclipse_when_loc(double tjd_start, int32_t ifl, double *geopos, double *tret, double *attr, int32_t backward, char *serr);
int32_t swe_pheno_ut(double tjd_ut, int32_t ipl, int32_t iflag, double *attr, char *serr);
void swe_azalt(double tjd_ut, int32_t calc_flag, double *geopos, double atpress, double attemp, double *xin, double *xaz);
int32_t swe_rise_trans_true_hor(double tjd_ut, int32_t ipl, char *starname, int32_t epheflag, int32_t rsmi, double *geopos, double atpress, double attemp, double horhgt, double *tret, char *serr);
int32_t swe_rise_trans(double tjd_ut, int32_t ipl, char *starname, int32_t epheflag, int32_t rsmi, double *geopos, double atpress, double attemp, double *tret, char *serr);
int32_t swe_nod_aps_ut(double tjd_ut, int32_t ipl, int32_t iflag, int32_t method, double *xnasc, double *xndsc, double *xperi, double *xaphe, char *serr);
int32_t swe_gauquelin_sector(double t_ut, int32_t ipl, char *starname, int32_t iflag, int32_t imeth, double *geopos, double atpress, double attemp, double *dgsect, char *serr);
int32_t swe_get_orbital_elements(double tjd_et, int32_t ipl, int32_t iflag, double *dret, char *serr);
int32_t swe_orbit_max_min_true_distance(double tjd_et, int32_t ipl, int32_t iflag, double *dmax, double *dmin, double *dtrue, char *serr);
double swe_deltat_ex(double tjd, int32_t iflag, char *serr);
double swe_sidtime(double tjd_ut);
double swe_sidtime0(double tjd_ut, double eps, double nut);
int32_t swe_calc(double tjd, int ipl, int32_t iflag, double *xx, char *serr);
int32_t swe_calc_pctr(double tjd, int32_t ipl, int32_t iplctr, int32_t iflag, double *xxret, char *serr);
int32_t swe_fixstar(char *star, double tjd, int32_t iflag, double *xx, char *serr);
int32_t swe_fixstar_mag(char *star, double *mag, char *serr);
int32_t swe_pheno(double tjd, int32_t ipl, int32_t iflag, double *attr, char *serr);
int32_t swe_nod_aps(double tjd_et, int32_t ipl, int32_t iflag, int32_t method, double *xnasc, double *xndsc, double *xperi, double *xaphe, char *serr);
int32_t swe_get_ayanamsa_ex(double tjd_et, int32_t iflag, double *daya, char *serr);
int32_t swe_time_equ(double tjd, double *te, char *serr);
int swe_houses_ex(double tjd_ut, int32_t iflag, double geolat, double geolon, int hsys, double *cusps, double *ascmc);
void swe_cotrans(double *xpo, double *xpn, double eps);
void swe_set_jpl_file(const char *fname);
double swe_solcross_ut(double x2cross, double jd_ut, int32_t flag, char *serr);
double swe_mooncross_ut(double x2cross, double jd_ut, int32_t flag, char *serr);
double swe_mooncross_node_ut(double jd_ut, int32_t flag, double *xlon, double *xlat, char *serr);
int32_t swe_helio_cross_ut(int32_t ipl, double x2cross, double jd_ut, int32_t iflag, int32_t dir, double *jd_cross, char *serr);
