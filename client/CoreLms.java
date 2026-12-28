import java.io.IOException;
import java.util.List;

public class CoreLms implements Lms {
    private final String url;
    private final String token;

    public CoreLms(String url, String token) {
        this.url = url;
        this.token = token;
    }

    public String getName() {
        return "LearnStand";
    }

    public List<String> getCourses() throws LmsException {
        String answer;
        try {
            answer = Net.get(url + "/webservice/rest/server.php?moodlewsrestformat=json"
                    + "&wsfunction=core_course_get_courses&wstoken=" + token);
        } catch (IOException e) {
            // Текст берём из e, адрес с токеном в сообщение не попадает.
            throw new LmsException(e.getMessage() == null ? "no connection" : e.getMessage());
        } catch (IllegalArgumentException e) {
            throw new LmsException("bad address");
        }
        // Платформа отвечает HTTP 200 даже при ошибке: смотрим поле errorcode.
        List<String> error = Net.values(answer, "errorcode");
        if (!error.isEmpty()) throw new LmsException(error.get(0));
        if (!answer.trim().startsWith("[")) throw new LmsException("unexpected answer");
        return Net.values(answer, "fullname");
    }
}
